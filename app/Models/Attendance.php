<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Guarded(['id'])]
#[Hidden(['in_photo_path', 'out_photo_path', 'in_ip', 'out_ip', 'in_risk_score', 'in_risk_flags', 'out_risk_score', 'out_risk_flags'])]
class Attendance extends Model
{
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'in_at' => 'datetime:Y-m-d H:i:s',
            'out_at' => 'datetime:Y-m-d H:i:s',
            'photos_pruned_at' => 'datetime',
            'in_ip_is_office' => 'boolean',
            'out_ip_is_office' => 'boolean',
            'in_risk_score' => 'integer',
            'in_risk_flags' => 'array',
            'out_risk_score' => 'integer',
            'out_risk_flags' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inOffice(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'in_office_id');
    }

    public function outOffice(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'out_office_id');
    }

    public function workDuration(): string
    {
        if (! $this->in_at || ! $this->out_at) {
            return '00:00:00';
        }

        $seconds = max(0, $this->out_at->timestamp - $this->in_at->timestamp);

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
