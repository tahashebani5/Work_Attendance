<?php

namespace Tests\Concerns;

use App\Http\Controllers\Api\Admin\AuthController;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/** Calls to the admin API (/api/v1/admin) with a real admin dashboard token. */
trait AdminApi
{
    protected function adminApi(string $method, string $uri, array $data = [], ?User $as = null, bool $multipart = false): TestResponse
    {
        $user = $as ?? $this->admin;
        $token = $user->createToken(AuthController::TOKEN_NAME, ['admin'])->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json', 'Accept-Language' => 'en'];
        $url = '/api/v1/admin/'.ltrim($uri, '/');

        // A phone token may be cached from an earlier call in the same test: start clean, end clean.
        $this->app['auth']->forgetGuards();
        $response = $multipart
            ? $this->call(strtoupper($method), $url, $data, [], array_filter($data, fn ($v) => $v instanceof \Illuminate\Http\UploadedFile), $this->transformHeadersToServerVars($headers))
            : $this->json($method, $url, $data, $headers);
        $this->app['auth']->forgetGuards();

        return $response;
    }
}
