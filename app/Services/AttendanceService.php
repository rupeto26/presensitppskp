<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Office;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AttendanceService
{
    public function __construct(
        private SettingService $settings,
        private GeoService $geo,
        private IpMatcher $ips,
        private FaceMatcher $faces,
        private LocationRiskService $locationRisk,
    ) {}

    public function record(User $user, array $input, string $ip, string $snapshot): array
    {
        $settings = $this->settings->all();

        $newPath = null;
        $oldPath = null;

        try {
            $result = DB::transaction(function () use (
                $user, $input, $ip, $snapshot, $settings, &$newPath, &$oldPath
            ) {
                // Lock the user even when today's attendance row does not exist yet.
                $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
                abort_unless($lockedUser->role === 'pegawai' && $lockedUser->is_active && ! $lockedUser->must_change_password, 403);

                $now = now('Asia/Jakarta')->startOfSecond();
                $date = $now->toDateString();
                $side = $now->format('H:i') < $settings['jam_batas_masuk_keluar'] ? 'in' : 'out';
                if (! empty($input['confirm_overwrite']) && ($input['confirm_target'] ?? null) !== "{$date}:{$side}") {
                    throw ValidationException::withMessages(['confirm_target' => 'Periode presensi sudah berubah. Ulangi verifikasi.']);
                }

                $offices = $this->activeOffices(lock: true);
                $office = null;
                $distance = null;
                foreach ($offices as $candidate) {
                    $meters = $this->geo->distance($input['latitude'], $input['longitude'], $candidate->latitude, $candidate->longitude);
                    if ($distance === null || $meters < $distance) {
                        $office = $candidate;
                        $distance = $meters;
                    }
                }

                $inRadius = $office !== null && $distance <= $office->radius_m;
                $officeIp = $office !== null && $this->ips->matches($ip, $office->ips()->sharedLock()->pluck('cidr'));
                $wifiOutage = $inRadius && ! $officeIp && $office->wifiOutageActive();
                $wfo = $inRadius && ($officeIp || $wifiOutage);
                $wfhLocation = null;
                if (! $wfo && $settings['wfh_allowed'] === '1') {
                    $wfhDistance = null;
                    foreach ($this->activeWfhLocations($lockedUser, $now, lock: true) as $candidate) {
                        $meters = $this->geo->distance($input['latitude'], $input['longitude'], $candidate->latitude, $candidate->longitude);
                        if ($meters <= $candidate->radius_m && ($wfhDistance === null || $meters < $wfhDistance)) {
                            $wfhLocation = $candidate;
                            $wfhDistance = $meters;
                        }
                    }
                }
                $maxAccuracy = (int) $settings['max_gps_accuracy_m'];
                if ($inRadius && $officeIp) {
                    $maxAccuracy = max($maxAccuracy, (int) $settings['max_gps_accuracy_office_m']);
                }
                if ($input['accuracy'] > $maxAccuracy) {
                    throw ValidationException::withMessages(['accuracy' => 'Akurasi GPS terlalu rendah.']);
                }

                if (! $wfo && ! $wfhLocation) {
                    throw ValidationException::withMessages(['latitude' => $inRadius
                        ? 'Sambungkan ke Wi-Fi kantor untuk presensi WFO.'
                        : 'Anda berada di luar radius kantor dan lokasi WFH yang terdaftar.']);
                }

                $pending = [
                    'at' => $now->toDateTimeString(),
                    'mode' => $wfo ? 'WFO' : 'WFH',
                    'distance_m' => $distance,
                    'office' => $office?->name,
                    'wfh_location' => $wfhLocation?->name,
                    'ip_is_office' => $officeIp,
                ];

                $reference = $lockedUser->face_descriptor;
                if (! $this->faces->isDescriptor($reference)) {
                    throw ValidationException::withMessages(['face_descriptor' => 'Foto referensi belum didaftarkan.']);
                }

                $faceDistance = $this->faces->distance($input['face_descriptor'], $reference);
                if ($faceDistance > (float) $settings['face_threshold']) {
                    throw ValidationException::withMessages(['face_descriptor' => 'Wajah tidak cocok dengan referensi.']);
                }

                $risk = $this->locationRisk->assess($lockedUser, $input, $wfo, $officeIp, $now);
                $rejectThreshold = (int) $settings['risk_reject_threshold'];
                if ($rejectThreshold > 0 && $risk['score'] >= $rejectThreshold) {
                    throw ValidationException::withMessages(['latitude' => 'Lokasi tidak dapat diverifikasi, hubungi admin']);
                }

                $attendance = $lockedUser->attendances()->firstOrNew(['date' => $date]);
                if ($attendance->{$side.'_at'} && empty($input['confirm_overwrite'])) {
                    return [
                        'side' => $side,
                        'existing' => [
                            'at' => $attendance->{$side.'_at'}->toDateTimeString(),
                            'mode' => $attendance->{$side.'_mode'},
                            'distance_m' => $attendance->{$side.'_distance_m'},
                            'office' => $attendance->{$side.'Office'}?->name,
                            'wfh_location' => $attendance->{$side.'WfhLocation'}?->name,
                        ],
                        'pending' => $pending,
                    ];
                }

                $oldPath = $attendance->{$side.'_photo_path'};
                $newPath = 'attendance/'.$now->format('Y/m').'/'.Str::uuid().'.jpg';
                abort_unless(Storage::disk('local')->put($newPath, $snapshot), 500, 'Foto presensi gagal disimpan.');

                foreach ([
                    'at' => $now,
                    'latitude' => $input['latitude'],
                    'longitude' => $input['longitude'],
                    'accuracy_m' => $input['accuracy'],
                    'distance_m' => $pending['distance_m'],
                    'office_id' => $office?->id,
                    'wfh_location_id' => $wfhLocation?->id,
                    'wifi_outage' => $wifiOutage,
                    'ip' => $ip,
                    'ip_is_office' => $officeIp,
                    'mode' => $pending['mode'],
                    'photo_path' => $newPath,
                    'face_distance' => $faceDistance,
                    'note' => $wifiOutage ? Attendance::WIFI_OUTAGE_NOTE : null,
                    'risk_score' => $risk['score'],
                    'risk_flags' => $risk['flags'],
                ] as $field => $value) {
                    $attendance->{$side.'_'.$field} = $value;
                }

                if ($side === 'in') {
                    $attendance->late_minutes = max(0, (int) $now->copy()->setTimeFromTimeString($settings['jam_masuk'])->diffInMinutes($now));
                } else {
                    $attendance->early_leave_minutes = max(0, (int) $now->diffInMinutes($now->copy()->setTimeFromTimeString($settings['jam_pulang'])));
                }

                $attendance->save();

                return ['side' => $side, 'attendance' => $attendance->refresh()->load(['inOffice', 'outOffice', 'inWfhLocation', 'outWfhLocation'])];
            });
        } catch (Throwable $exception) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }

            throw $exception;
        }

        if ($oldPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return $result;
    }

    public function activeOffices(bool $lock = false)
    {
        return Office::query()->where('is_active', true)->orderBy('id')
            ->when($lock, fn ($query) => $query->sharedLock())->get();
    }

    public function officesForPage(string $ip): array
    {
        return $this->activeOffices()->load('ips')->map(fn (Office $office) => [
            'id' => $office->id,
            'name' => $office->name,
            'latitude' => $office->latitude,
            'longitude' => $office->longitude,
            'radius_m' => $office->radius_m,
            'ip_is_office' => $this->ips->matches($ip, $office->ips->pluck('cidr')),
            'wifi_outage' => $office->wifiOutageActive(),
        ])->all();
    }

    public function activeWfhLocations(User $user, CarbonInterface $date, bool $lock = false)
    {
        return $user->wfhLocations()->validOn($date)->orderBy('id')
            ->when($lock, fn ($query) => $query->sharedLock())
            ->get(['id', 'name', 'latitude', 'longitude', 'radius_m']);
    }
}
