<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonInterface;

class LocationRiskService
{
    public const FEW_SAMPLES = 'FEW_SAMPLES';

    public function __construct(private GeoService $geo) {}

    public function assess(User $user, array $location, bool $atOffice, bool $officeIp, CarbonInterface $now): array
    {
        $samples = $location['samples'] ?? [];
        $timezone = $location['client_timezone'] ?? null;
        $earliest = $now->copy()->subDays(30)->toDateString();
        $today = $now->toDateString();
        $history = $user->attendances()->whereBetween('date', [$earliest, $today])
            ->get(['date', 'in_at', 'in_latitude', 'in_longitude', 'out_at', 'out_latitude', 'out_longitude']);

        $latitude = (float) $location['latitude'];
        $longitude = (float) $location['longitude'];
        $repeat = false;
        $last = null;
        $lastTimestamp = $now->timestamp - 86_400;

        foreach ($history as $attendance) {
            foreach (['in', 'out'] as $side) {
                $at = $attendance->{$side.'_at'};
                $lat = $attendance->{$side.'_latitude'};
                $lng = $attendance->{$side.'_longitude'};
                if ($at === null || $lat === null || $lng === null || $at->timestamp > $now->timestamp) {
                    continue;
                }

                if (! $officeIp && $attendance->date->toDateString() !== $today
                    && round($latitude, 7) === round((float) $lat, 7)
                    && round($longitude, 7) === round((float) $lng, 7)) {
                    $repeat = true;
                }

                if ($at->timestamp >= $lastTimestamp) {
                    $last = [(float) $lat, (float) $lng];
                    $lastTimestamp = $at->timestamp;
                }
            }
        }

        $flags = array_filter([
            'IP_MISMATCH' => $atOffice && ! $officeIp ? 40 : 0,
            'STATIC_SAMPLES' => ! $officeIp && $this->staticSamples($samples) ? 30 : 0,
            'REPEAT_COORD' => $repeat ? 30 : 0,
            self::FEW_SAMPLES => ! $officeIp && count($samples) < 3 ? 15 : 0,
            'ROUND_ACCURACY' => $this->roundAccuracy($samples) ? 15 : 0,
            'IMPOSSIBLE_TRAVEL' => $last !== null && $this->impossibleTravel($last, $latitude, $longitude, $now->timestamp - $lastTimestamp) ? 25 : 0,
            'TIMEZONE_MISMATCH' => $timezone !== null && ! in_array($timezone, ['Asia/Jakarta', 'Asia/Pontianak', 'Asia/Makassar', 'Asia/Jayapura'], true) ? 10 : 0,
        ]);

        return ['score' => min(100, array_sum($flags)), 'flags' => array_keys($flags)];
    }

    private function staticSamples(array $samples): bool
    {
        if (count($samples) < 3) {
            return false;
        }

        $first = $samples[0];
        foreach ($samples as $sample) {
            if (round((float) $sample['lat'], 6) !== round((float) $first['lat'], 6)
                || round((float) $sample['lng'], 6) !== round((float) $first['lng'], 6)) {
                return false;
            }
        }

        return true;
    }

    private function roundAccuracy(array $samples): bool
    {
        if ($samples === []) {
            return false;
        }

        foreach ($samples as $sample) {
            $accuracy = (float) $sample['accuracy'];
            if ($accuracy > 5 || floor($accuracy) !== $accuracy) {
                return false;
            }
        }

        return true;
    }

    private function impossibleTravel(array $last, float $latitude, float $longitude, int $seconds): bool
    {
        $meters = $this->geo->distanceInMeters($latitude, $longitude, ...$last);

        return $meters > 2_000 && $meters * 3.6 > 150 * $seconds;
    }
}
