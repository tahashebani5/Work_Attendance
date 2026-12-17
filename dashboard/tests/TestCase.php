<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** A signed-in admin (the session the sign-in page would create). */
    protected function signedIn(bool $admin = true): static
    {
        return $this->withSession([
            'api_token' => 'test-token',
            'api_user' => ['id' => 1, 'name' => 'مدير النظام', 'is_admin' => $admin, 'is_manager' => ! $admin],
            'api_badges' => ['at' => time(), 'requests' => 2, 'exits' => 1, 'devices' => 0, 'offline' => 0],
        ]);
    }
}
