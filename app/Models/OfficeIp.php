<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['office_id', 'cidr', 'label'])]
class OfficeIp extends Model
{
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }
}
