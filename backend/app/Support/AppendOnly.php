<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Database triggers that make a table append-only: any UPDATE or DELETE is refused
 * by the database itself, whatever code or user sends it.
 */
class AppendOnly
{
    public static function protect(string $table): void
    {
        foreach (['update' => 'UPDATE', 'delete' => 'DELETE'] as $name => $event) {
            $trigger = "{$table}_no_{$name}";
            $message = "{$table} is append-only";

            DB::unprepared(match (self::driver()) {
                'mysql', 'mariadb' => "CREATE TRIGGER {$trigger} BEFORE {$event} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'",
                'sqlite' => "CREATE TRIGGER {$trigger} BEFORE {$event} ON {$table} BEGIN SELECT RAISE(ABORT, '{$message}'); END",
            });
        }
    }

    public static function release(string $table): void
    {
        self::driver();

        foreach (['update', 'delete'] as $name) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_{$name}");
        }
    }

    private static function driver(): string
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new RuntimeException("Append-only triggers are not supported on [{$driver}].");
        }

        return $driver;
    }
}
