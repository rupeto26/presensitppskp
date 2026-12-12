<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['date', 'name', 'type', 'source'])]
class Holiday extends Model
{
    public const TYPES = [
        'libur_nasional' => 'Libur nasional',
        'cuti_bersama' => 'Cuti bersama',
    ];
}
