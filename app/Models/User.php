<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name', 'email', 'password', 'username', 'nik', 'unit_id', 'employee_type_id',
    'role', 'must_change_password', 'is_active', 'reference_photo_path', 'face_descriptor',
])]
#[Hidden(['password', 'remember_token', 'reference_photo_path', 'face_descriptor', 'nik'])]
class User extends Authenticatable
{
    public const DEFAULT_PASSWORD = '12345678';

    public const USERNAME_PATTERN = '/\A[a-z0-9_.-]+\z/i';

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'role' => 'pegawai',
        'must_change_password' => true,
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'nik' => 'string',
            'must_change_password' => 'boolean',
            'is_active' => 'boolean',
            'face_descriptor' => 'array',
        ];
    }

    public function maskedNik(): ?string
    {
        return $this->nik === null ? null : str_repeat('•', 12).substr($this->nik, -4);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function employeeType(): BelongsTo
    {
        return $this->belongsTo(EmployeeType::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function wfhLocations(): HasMany
    {
        return $this->hasMany(WfhLocation::class);
    }
}
