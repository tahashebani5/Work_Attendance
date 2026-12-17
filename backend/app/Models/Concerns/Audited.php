<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes an audit log row when a signed-in admin or manager creates, changes or deletes the model
 * from the admin panel. Changes made by the system (scheduler, the phone app) are not logged here.
 */
trait Audited
{
    public static function bootAudited(): void
    {
        static::created(fn (Model $m) => self::audit('created', $m, $m->getAttributes()));
        static::updated(fn (Model $m) => self::audit('updated', $m, self::diff($m)));
        static::deleted(fn (Model $m) => self::audit('deleted', $m, []));
    }

    private static function audit(string $action, Model $model, array $changes): void
    {
        if (! self::byAdmin() || app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        if ($action === 'updated' && $changes === []) {
            return;
        }

        AuditLog::record($action, $model, $changes);
    }

    /**
     * Changes are logged when an admin makes them: signed in to the web (tests, tinker) or
     * calling the admin API with an admin dashboard token. Employees' own phone calls are not logged here.
     */
    private static function byAdmin(): bool
    {
        if (Auth::guard('web')->check()) {
            return true;
        }

        // Only look at a user the auth middleware already resolved (never resolve one here).
        $guard = Auth::guard();
        $user = method_exists($guard, 'hasUser') && $guard->hasUser() ? $guard->user() : null;
        $token = $user && method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;

        return $token !== null && ($token->name ?? null) === \App\Http\Controllers\Api\Admin\AuthController::TOKEN_NAME;
    }

    /** ['field' => [old, new]] for every changed field. */
    private static function diff(Model $model): array
    {
        $diff = [];
        foreach (array_diff_key($model->getChanges(), array_flip(AuditLog::HIDDEN)) as $field => $new) {
            $diff[$field] = [$model->getOriginal($field), $new];
        }
        if (array_key_exists('password', $model->getChanges())) {
            $diff['password'] = ['•••', '•••'];
        }

        return $diff;
    }
}
