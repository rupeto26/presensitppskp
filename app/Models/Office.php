<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'latitude', 'longitude', 'radius_m', 'is_active'])]
class Office extends Model
{
    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'is_active' => 'boolean'];
    }

    public function ips(): HasMany
    {
        return $this->hasMany(OfficeIp::class);
    }

    public function arrivals(): HasMany
    {
        return $this->hasMany(Attendance::class, 'in_office_id');
    }

    public function departures(): HasMany
    {
        return $this->hasMany(Attendance::class, 'out_office_id');
    }
}
