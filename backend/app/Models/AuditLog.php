<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/** Who changed what in the admin panel, and when. Rows are never edited. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /** Never written to the log. */
    public const HIDDEN = ['password', 'remember_token', 'fcm_token', 'updated_at', 'created_at', 'kiosk_token'];

    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'changes', 'ip'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, ?Model $subject = null, array $changes = [], ?string $label = null): self
    {
        // Secrets are dropped; a changed password is only shown as masked dots.
        $changes = array_filter($changes, fn ($value, $key) => ! in_array($key, self::HIDDEN, true) || $value === ['•••', '•••'], ARRAY_FILTER_USE_BOTH);

        return self::create([
            'user_id' => Auth::guard('web')->id() ?? Auth::id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $label ?? ($subject ? self::labelFor($subject) : null),
            'changes' => $changes ?: null,
            'ip' => request()?->ip(),
        ]);
    }

    private static function labelFor(Model $subject): ?string
    {
        foreach (['name', 'title', 'employee_code', 'device_uid'] as $field) {
            if (filled($subject->getAttribute($field))) {
                return (string) $subject->getAttribute($field);
            }
        }

        return '#'.$subject->getKey();
    }
}
