<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'latitude', 'longitude', 'radius_m', 'is_active', 'wifi_outage_until', 'wifi_outage_reason', 'wifi_outage_by'])]
#[Hidden(['wifi_outage_until', 'wifi_outage_reason', 'wifi_outage_by'])]
class Office extends Model
{
    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'is_active' => 'boolean', 'wifi_outage_until' => 'datetime'];
    }

    public function wifiOutageActive(): bool
    {
        return $this->wifi_outage_until?->isFuture() ?? false;
    }

    public function outageLogs(): HasMany
    {
        return $this->hasMany(OfficeWifiOutageLog::class);
    }

    public function outageBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'wifi_outage_by');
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
