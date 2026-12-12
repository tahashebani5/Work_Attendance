<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_EMPLOYEE = 'employee';

    protected $fillable = [
        'name', 'email', 'password', 'role', 'employee_code', 'phone', 'department', 'job_title',
        'work_location_id', 'shift_id', 'selfie_policy_id', 'selfie_exempt', 'tracking_exempt',
        'face_photo_path', 'is_active',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'selfie_exempt' => 'boolean',
            'tracking_exempt' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function workLocation(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function selfiePolicy(): BelongsTo
    {
        return $this->belongsTo(SelfiePolicy::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function areaExits(): HasMany
    {
        return $this->hasMany(AreaExit::class);
    }

    public function selfieRequests(): HasMany
    {
        return $this->hasMany(SelfieRequest::class);
    }

    /** The selfie policy that applies to this employee, or null when selfies are off for them. */
    public function effectiveSelfiePolicy(): ?SelfiePolicy
    {
        if ($this->selfie_exempt) {
            return null;
        }

        $policy = $this->selfiePolicy ?? SelfiePolicy::query()->where('is_default', true)->first();

        return $policy?->is_active ? $policy : null;
    }

    /** FCM tokens of the employee's approved devices. */
    public function pushTokens(): array
    {
        return $this->devices()
            ->where('is_approved', true)
            ->whereNotNull('fcm_token')
            ->pluck('fcm_token')
            ->all();
    }

    public function scopeEmployees($query)
    {
        return $query->where('role', self::ROLE_EMPLOYEE);
    }
}
