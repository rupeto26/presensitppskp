<?php

namespace App\Http\Controllers;

use App\Models\Office;
use App\Models\User;
use App\Services\FaceMatcher;
use App\Services\SettingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __invoke(Request $request, SettingService $settings, FaceMatcher $face): View
    {
        $user = $request->user()->loadMissing(['unit', 'employeeType']);
        $isEmployee = $user->role === 'pegawai';
        $hasPhoto = $user->reference_photo_path && Storage::disk('local')->exists($user->reference_photo_path);
        $type = $user->employeeType?->name;
        $unit = $user->unit?->name;
        $fields = [
            'Nama pengguna' => $user->username,
            'NIK' => filled($user->nik) ? ($isEmployee ? $user->maskedNik() : $user->nik) : null,
            'Alamat surel' => $user->email,
        ];
        $missing = collect([
            'NIK' => $fields['NIK'],
            ...($isEmployee ? ['unit kerja' => $unit, 'tipe pegawai' => $type] : []),
            'alamat surel' => $user->email,
            'nama pengguna' => $user->username,
        ])->filter(fn ($value) => blank($value))->keys()->join(', ', ' dan ');

        $offices = $isEmployee ? Office::query()->where('is_active', true)->orderBy('name')
            ->get(['name', 'radius_m', 'wifi_outage_until'])->map(fn (Office $office) => [
                'name' => $office->name,
                'condition' => "Dalam radius {$office->radius_m} m".($office->wifiOutageActive()
                    ? ', Wi-Fi kantor sedang gangguan'
                    : ' dengan Wi-Fi kantor'),
            ]) : [];
        $wfhAllowed = $isEmployee && $settings->all()['wfh_allowed'] === '1';

        return view('profil', [
            'name' => $user->name,
            'photoUrl' => $hasPhoto ? route('reference.photo', $user) : null,
            'initials' => Str::upper(Str::of($user->name)->trim()->split('/\s+/u')->take(2)
                ->map(fn (string $part) => mb_substr($part, 0, 1))->implode('')),
            'isEmployee' => $isEmployee,
            'hasReference' => $hasPhoto && $face->isDescriptor($user->face_descriptor),
            'affiliation' => collect([$type, $unit])->filter(fn ($value) => filled($value))->implode(', '),
            'fields' => array_map(fn ($value) => filled($value) ? $value : null, $fields),
            'missing' => Str::ucfirst($missing),
            'offices' => $offices,
            'wfhAllowed' => $wfhAllowed,
            'wfhLocations' => $wfhAllowed ? $this->wfhLocations($user) : [],
        ]);
    }

    private function wfhLocations(User $user): array
    {
        $today = today('Asia/Jakarta');
        $locations = [];

        foreach ($user->wfhLocations()->orderBy('id')->get(['name', 'is_active', 'valid_from', 'valid_until']) as $location) {
            $status = $location->validityStatus($today);
            if (in_array($status, ['expired', 'inactive'], true)) {
                continue;
            }

            $from = $location->valid_from->locale('id')->translatedFormat('j M Y');
            $locations[] = [
                'name' => $location->name,
                'upcoming' => $status === 'upcoming',
                'period' => match ($status) {
                    'upcoming' => 'Mulai '.$from,
                    'open' => "Sejak {$from}, tanpa batas akhir",
                    'limited' => $from.' – '.$location->valid_until->locale('id')->translatedFormat('j M Y'),
                },
            ];
        }

        return $locations;
    }
}
