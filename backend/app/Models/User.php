<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasApiTokens, HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_EMPLOYEE = 'employee';

    protected $fillable = [
        'name', 'email', 'password', 'role', 'employee_code', 'phone', 'department_id', 'job_title',
        'work_location_id', 'shift_id', 'selfie_policy_id', 'selfie_exempt', 'tracking_exempt',
        'face_photo_path', 'is_active', 'annual_leave_days', 'check_in_photo', 'check_in_photo_kind',
    ];

    protected $hidden = ['password', 'remember_token'];

    /** Cached result of isManager() for this request. */
    private ?bool $managerCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'selfie_exempt' => 'boolean',
            'tracking_exempt' => 'boolean',
            'is_active' => 'boolean',
            'annual_leave_days' => 'integer',
        ];
    }

    /**
     * The photo the employee takes at check-in: null (no photo), 'selfie' or 'office'.
     * Automatic mode never takes a photo; otherwise the employee's override beats the system setting.
     */
    public function checkInPhotoRule(): ?string
    {
        if (Setting::attendanceMode() === 'auto') {
            return null;
        }

        if (($this->check_in_photo ?? Setting::get(Setting::CHECK_IN_PHOTO)) === 'off') {
            return null;
        }

        return $this->checkInPhotoKind();
    }

    /** Selfie or office photo: the employee's override, else the system setting. */
    public function checkInPhotoKind(): string
    {
        return $this->check_in_photo_kind ?? Setting::get(Setting::CHECK_IN_PHOTO_KIND);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /** An employee who manages at least one department. */
    public function isManager(): bool
    {
        return $this->managerCache ??= ! $this->isAdmin() && $this->managedDepartments()->exists();
    }

    /** Admins, and managers (who only see their own departments). */
    public function canUseAdminPanel(): bool
    {
        return $this->is_active && ($this->isAdmin() || $this->isManager());
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function managedDepartments(): HasMany
    {
        return $this->hasMany(Department::class, 'manager_id');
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

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class);
    }

    public function shiftAssignments(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class);
    }

    public function employeeRequests(): HasMany
    {
        return $this->hasMany(EmployeeRequest::class);
    }

    /** Managers of this employee's department (who get team alerts). */
    public function managers()
    {
        $managerId = $this->department?->manager_id;

        return $managerId && $managerId !== $this->id ? User::whereKey($managerId)->where('is_active', true)->get() : collect();
    }

    /**
     * Shift and work area on a given day: a dated assignment (rotation) wins over the default ones.
     *
     * @return array{shift: Shift|null, location: WorkLocation|null}
     */
    public function scheduleOn(CarbonInterface $date): array
    {
        $day = $date->toDateString();
        $assignment = $this->relationLoaded('shiftAssignments')
            ? $this->shiftAssignments->sortByDesc('starts_on')->first(fn (ShiftAssignment $a) => $a->covers($date))
            : $this->shiftAssignments()->with('shift', 'workLocation')
                ->whereDate('starts_on', '<=', $day)
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day))
                ->latest('starts_on')
                ->first();

        return [
            'shift' => $assignment?->shift ?? $this->shift,
            'location' => $assignment?->workLocation ?? $this->workLocation,
        ];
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

    /** Employees an admin-panel user may see: everyone for admins, their own departments for managers. */
    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        if ($viewer->isAdmin()) {
            return $query;
        }

        return $query->whereIn('department_id', $viewer->managedDepartments()->select('id'));
    }
}
