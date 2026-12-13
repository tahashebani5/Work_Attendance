<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The permanent log (proposal 5.6): who changed what, when and why. Entries are numbered (seq) and each
 * one carries a SHA-256 hash of its content and of the previous entry's hash, so any later change breaks
 * the chain (see App\Services\AuditChain). The database refuses UPDATE and DELETE on the table.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /** prev_hash of the first entry. */
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Never written to the log. */
    public const HIDDEN = ['password', 'remember_token', 'fcm_token', 'updated_at', 'created_at', 'kiosk_token'];

    /** The hashed fields, in hashing order. */
    private const HASHED = ['seq', 'user_id', 'actor_name', 'action', 'subject_type', 'subject_id', 'subject_label', 'changes', 'reason', 'ip', 'created_at'];

    protected $fillable = ['user_id', 'actor_name', 'action', 'subject_type', 'subject_id', 'subject_label', 'changes', 'reason', 'ip'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, ?Model $subject = null, array $changes = [], ?string $label = null, ?string $reason = null): self
    {
        // Secrets are dropped; a changed password is only shown as masked dots.
        $changes = array_filter($changes, fn ($value, $key) => ! in_array($key, self::HIDDEN, true) || $value === ['•••', '•••'], ARRAY_FILTER_USE_BOTH);
        $actor = Auth::guard('web')->user() ?? Auth::user();

        $attributes = [
            'user_id' => $actor?->getKey(),
            'actor_name' => $actor?->name,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $label ?? ($subject ? self::labelFor($subject) : null),
            'changes' => $changes ?: null,
            'reason' => $reason,
            'ip' => request()?->ip(),
        ];

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn () => self::appendEntry($attributes));
            } catch (UniqueConstraintViolationException $e) {
                // Another request took the same seq at the same moment: link to the new last entry.
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }

    /**
     * SHA-256 over the previous hash and the stored (raw) values, joined by new lines; null is ''.
     *
     * @param  array<string, mixed>  $raw  values exactly as stored in the table
     */
    public static function hashFor(array $raw, string $prevHash): string
    {
        $parts = [$prevHash];
        foreach (self::HASHED as $field) {
            $parts[] = (string) ($raw[$field] ?? '');
        }

        return hash('sha256', implode("\n", $parts));
    }

    private static function appendEntry(array $attributes): self
    {
        $last = self::query()->orderByDesc('seq')->lockForUpdate()->first(['seq', 'hash']);

        $log = new self($attributes);
        $log->seq = ($last?->seq ?? 0) + 1;
        $log->prev_hash = $last?->hash ?? self::GENESIS;
        $log->created_at = $log->freshTimestamp();
        $log->hash = self::hashFor($log->getAttributes(), $log->prev_hash);
        $log->save();

        return $log;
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
