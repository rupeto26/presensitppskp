<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\FaceMatcher;
use App\Services\SettingService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AttendanceController extends Controller
{
    public function home(Request $request, SettingService $settings)
    {
        $now = now('Asia/Jakarta');

        return view('beranda', [
            'attendance' => $request->user()->attendances()->where('date', $now->toDateString())->first(),
            'sideLabel' => $now->format('H:i') < $settings->all()['jam_batas_masuk_keluar'] ? 'Masuk' : 'Keluar',
            'today' => $now,
        ]);
    }

    public function referencePhoto(Request $request, User $user)
    {
        abort_unless($request->user()->is($user) || $request->user()->role === 'admin', 403);
        $path = $user->reference_photo_path;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function show(Request $request, AttendanceService $service, SettingService $settings, FaceMatcher $face)
    {
        $user = $request->user();
        $hasReference = $face->isDescriptor($user->face_descriptor)
            && $user->reference_photo_path
            && Storage::disk('local')->exists($user->reference_photo_path);

        return view('presensi', [
            'hasReference' => $hasReference,
            'offices' => $hasReference ? $service->officesForPage($request->ip()) : [],
            'wfhLocations' => $hasReference && $settings->all()['wfh_allowed'] === '1'
                ? $service->activeWfhLocations($user, today('Asia/Jakarta')) : [],
            'maxGpsAccuracy' => $hasReference ? $settings->all()['max_gps_accuracy_m'] : null,
            'maxGpsAccuracyOffice' => $hasReference ? $settings->all()['max_gps_accuracy_office_m'] : null,
            'user' => $user,
        ]);
    }

    public function status(Request $request, AttendanceService $service, SettingService $settings)
    {
        $user = $request->user();
        $today = today('Asia/Jakarta');

        return response()->json([
            'attendance' => $user->attendances()->where('date', $today->toDateString())
                ->with(['inOffice', 'outOffice', 'inWfhLocation:id,name', 'outWfhLocation:id,name'])->first(),
            'offices' => $service->activeOffices(),
            'wfh_locations' => $user->role === 'pegawai' && $settings->all()['wfh_allowed'] === '1'
                ? $service->activeWfhLocations($user, $today) : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, AttendanceService $service, FaceMatcher $face)
    {
        $finite = function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_finite((float) $value)) {
                $fail('Nilai :attribute harus berupa angka berhingga.');
            }
        };
        $location = $request->validate([
            'samples' => ['bail', 'required', 'array', 'list', 'between:1,10'],
            'samples.*' => ['required', 'array:lat,lng,accuracy,ts'],
            'samples.*.lat' => ['bail', 'required', 'numeric', $finite, 'between:-90,90'],
            'samples.*.lng' => ['bail', 'required', 'numeric', $finite, 'between:-180,180'],
            'samples.*.accuracy' => ['bail', 'required', 'numeric', $finite, 'min:0'],
            'samples.*.ts' => ['bail', 'required', 'numeric', $finite, 'min:0'],
            'client_timezone' => ['required', 'string', 'max:255'],
        ]);

        $best = $location['samples'][0];
        $first = (float) $best['ts'];
        $previous = null;
        foreach ($location['samples'] as $sample) {
            $timestamp = (float) $sample['ts'];
            if (($previous !== null && $timestamp <= $previous) || $timestamp - $first > 30_000) {
                throw ValidationException::withMessages(['samples' => 'Waktu sampel lokasi harus berurutan dengan rentang maksimal 30 detik.']);
            }
            $previous = $timestamp;

            if ((float) $sample['accuracy'] < (float) $best['accuracy']) {
                $best = $sample;
            }
        }

        $request->merge(['latitude' => $best['lat'], 'longitude' => $best['lng'], 'accuracy' => $best['accuracy']]);

        $input = $request->validate([
            'latitude' => ['bail', 'required', 'numeric', $finite, 'between:-90,90'],
            'longitude' => ['bail', 'required', 'numeric', $finite, 'between:-180,180'],
            'accuracy' => ['bail', 'required', 'numeric', $finite, 'min:0'],
            'face_descriptor' => ['required', $face],
            'snapshot' => ['required'],
            'confirm_overwrite' => ['sometimes', 'boolean'],
            'confirm_target' => ['required_if_accepted:confirm_overwrite', 'filled', 'string', 'regex:/\A[0-9]{4}-[0-9]{2}-[0-9]{2}:(in|out)\z/'],
        ]);
        $result = $service->record($request->user(), $input + $location, $request->ip(), $this->jpeg($input['snapshot']));

        if (isset($result['existing'])) {
            $label = $result['side'] === 'in' ? 'Masuk' : 'Keluar';
            $time = substr($result['existing']['at'], 11, 8);
            $message = "Anda telah melakukan Presensi {$label} pukul {$time}. Apakah Anda mau melakukan presensi kembali?";

            return response()->json(['message' => $message] + $result, 409);
        }

        return response()->json($result);
    }

    public function snapshot(Attendance $attendance, string $side)
    {
        $path = $attendance->{$side.'_photo_path'};
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404, 'Foto presensi tidak ditemukan.');

        return $disk->response($path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function jpeg(mixed $snapshot): string
    {
        $limit = 500 * 1024;
        $bytes = false;

        if ($snapshot instanceof UploadedFile && $snapshot->isValid() && $snapshot->getSize() <= $limit) {
            $bytes = $snapshot->getContent();
        } elseif (is_string($snapshot) && strlen($snapshot) <= 4 * (int) ceil($limit / 3) + 23) {
            $encoded = str_starts_with($snapshot, 'data:image/jpeg;base64,') ? substr($snapshot, 23) : $snapshot;
            $bytes = base64_decode($encoded, true);
        }

        if (! $bytes || strlen($bytes) > $limit || (@getimagesizefromstring($bytes)[2] ?? null) !== IMAGETYPE_JPEG) {
            throw ValidationException::withMessages(['snapshot' => 'Foto presensi harus berupa JPEG dengan ukuran maksimal 500 KB.']);
        }

        return $bytes;
    }
}
