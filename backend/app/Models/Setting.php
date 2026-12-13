<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * System-wide settings chosen by the admin. Every change is written to the permanent log with a reason.
 */
class Setting extends Model
{
    public const ATTENDANCE_MODE = 'attendance_mode';     // manual | auto

    public const CHECK_IN_PHOTO = 'check_in_photo';       // required | off

    public const CHECK_IN_PHOTO_KIND = 'check_in_photo_kind'; // selfie | office

    public const OFFLINE_CHECK_IN = 'offline_check_in';   // on | off

    public const DEFAULTS = [
        self::ATTENDANCE_MODE => 'manual',
        self::CHECK_IN_PHOTO => 'required',
        self::CHECK_IN_PHOTO_KIND => 'selfie',
        self::OFFLINE_CHECK_IN => 'off',
    ];

    public const CREATED_AT = null;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];

    public static function get(string $key, ?string $default = null): ?string
    {
        $cache = self::cache();
        if (! $cache->offsetExists($key)) {
            $cache[$key] = static::query()->whereKey($key)->value('value');
        }

        return $cache[$key] ?? $default ?? self::DEFAULTS[$key] ?? null;
    }

    /** Store a value; a change is logged with the admin's reason. An unchanged value writes nothing. */
    public static function put(string $key, string $value, string $reason): void
    {
        $old = static::get($key);
        if ($old === $value) {
            return;
        }

        DB::transaction(function () use ($key, $value, $old, $reason) {
            static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            self::cache()[$key] = $value;
            AuditLog::record('setting_changed', null, [$key => [$old, $value]], $key, $reason);
        });
    }

    public static function attendanceMode(): string
    {
        return static::get(self::ATTENDANCE_MODE);
    }

    public static function offlineAllowed(): bool
    {
        return static::get(self::OFFLINE_CHECK_IN) === 'on';
    }

    /** Values read during this request, kept in the container so each request (and test) starts fresh. */
    private static function cache(): \ArrayObject
    {
        if (! app()->bound('settings.cache')) {
            app()->instance('settings.cache', new \ArrayObject);
        }

        return app('settings.cache');
    }
}
