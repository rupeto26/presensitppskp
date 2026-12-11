<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'name', 'latitude', 'longitude', 'radius_m', 'is_active', 'valid_from', 'valid_until'])]
class WfhLocation extends Model
{
    protected function casts(): array
    {
        return [
            'latitude' => 'float', 'longitude' => 'float', 'is_active' => 'boolean',
            'valid_from' => 'date', 'valid_until' => 'date',
        ];
    }

    #[Scope]
    protected function validOn(Builder $query, CarbonInterface $date): void
    {
        $day = $date->toDateString();

        $query->where('is_active', true)
            ->whereDate('valid_from', '<=', $day)
            ->where(fn (Builder $query) => $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', $day));
    }

    public function validityStatus(CarbonInterface $date): string
    {
        $day = $date->toDateString();
        $until = $this->valid_until?->toDateString();

        return match (true) {
            ! $this->is_active => 'inactive',
            $this->valid_from->toDateString() > $day => 'upcoming',
            $until === null => 'open',
            $until < $day => 'expired',
            default => 'limited',
        };
    }
}
