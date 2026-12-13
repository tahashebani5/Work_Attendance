<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests reset the database (RefreshDatabase). Refuse to start on anything but the in-memory
     * SQLite database, so a cached config (php artisan config:cache) can never point them at a
     * real database. This runs when the app is created, before any trait touches the database.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "Tests must run on SQLite :memory:, not [{$connection}: {$database}]. ".
                'Run "php artisan config:clear" and try again.'
            );
        }

        return $app;
    }
}
