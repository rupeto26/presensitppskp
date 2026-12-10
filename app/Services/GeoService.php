<?php

namespace App\Services;

class GeoService
{
    public function distance(float $latitude, float $longitude, float $officeLatitude, float $officeLongitude): int
    {
        return (int) round($this->distanceInMeters($latitude, $longitude, $officeLatitude, $officeLongitude));
    }

    public function distanceInMeters(float $latitude, float $longitude, float $targetLatitude, float $targetLongitude): float
    {
        $lat = deg2rad($targetLatitude - $latitude);
        $lon = deg2rad($targetLongitude - $longitude);
        $a = sin($lat / 2) ** 2 + cos(deg2rad($latitude)) * cos(deg2rad($targetLatitude)) * sin($lon / 2) ** 2;

        return 6_371_000 * 2 * asin(sqrt(min(1, $a)));
    }
}
