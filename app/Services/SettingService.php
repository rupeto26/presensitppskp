<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SettingService
{
    private const CACHE_KEY = 'presensi.settings';

    public const DEFAULTS = [
        'jam_masuk' => '08:15',
        'jam_pulang' => '17:00',
        'jam_batas_masuk_keluar' => '12:00',
        'face_threshold' => '0.5',
        'max_gps_accuracy_m' => '150',
        'max_gps_accuracy_office_m' => '500',
        'wfh_allowed' => '1',
        'risk_flag_threshold' => '40',
        'risk_reject_threshold' => '55',
        'photo_retention_months' => '1',
    ];

    public function all(bool $cached = true): array
    {
        if (! $cached) {
            return $this->stored();
        }

        return (Cache::get(self::CACHE_KEY) ?? Cache::lock(self::CACHE_KEY.'.lock', 10)->block(5,
            fn () => Cache::remember(self::CACHE_KEY, 300, $this->stored(...)),
        )) + self::DEFAULTS;
    }

    public function seedDefaults(): void
    {
        Cache::lock(self::CACHE_KEY.'.lock', 10)->block(5, function () {
            foreach (self::DEFAULTS as $key => $value) {
                Setting::firstOrCreate(['key' => $key], ['value' => $value]);
            }

            Cache::forget(self::CACHE_KEY);
        });
    }

    public function update(array $values): void
    {
        Cache::lock(self::CACHE_KEY.'.lock', 10)->block(5, function () use ($values) {
            DB::transaction(function () use ($values) {
                $this->validateCombined($values);
                foreach ($values as $key => $value) {
                    Setting::updateOrCreate(['key' => $key], ['value' => (string) (is_bool($value) ? (int) $value : $value)]);
                }
            });

            Cache::forget(self::CACHE_KEY);
        });
    }

    public function reset(string $key): void
    {
        Cache::lock(self::CACHE_KEY.'.lock', 10)->block(5, function () use ($key) {
            DB::transaction(function () use ($key) {
                $this->validateCombined([$key => self::DEFAULTS[$key]]);
                Setting::query()->whereKey($key)->delete();
            });
            Cache::forget(self::CACHE_KEY);
        });
    }

    private function stored(): array
    {
        return array_replace(self::DEFAULTS, Setting::query()->pluck('value', 'key')->all());
    }

    private function validateCombined(array $values): void
    {
        $settings = array_replace($this->stored(), $values);
        $months = $settings['photo_retention_months'];
        validator($settings, [
            'photo_retention_months' => ['bail', 'required', is_string($months) ? 'integer' : 'integer:strict', 'between:1,24'],
        ])->validate();

        if ($settings['jam_masuk'] >= $settings['jam_batas_masuk_keluar'] || $settings['jam_batas_masuk_keluar'] >= $settings['jam_pulang']) {
            throw ValidationException::withMessages([
                'jam_batas_masuk_keluar' => 'Jam masuk harus lebih awal dari batas jam masuk dan keluar, dan batas tersebut harus lebih awal dari jam pulang.',
            ]);
        }

        $reject = (int) $settings['risk_reject_threshold'];
        if ($reject > 0 && $reject < (int) $settings['risk_flag_threshold']) {
            throw ValidationException::withMessages([
                'risk_reject_threshold' => 'Ambang penolakan harus nol atau minimal sama dengan ambang penandaan lokasi.',
            ]);
        }
    }
}
