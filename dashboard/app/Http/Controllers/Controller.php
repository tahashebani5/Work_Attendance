<?php

namespace App\Http\Controllers;

use App\Services\SijilApi;
use Illuminate\Http\Client\Response as ApiResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

abstract class Controller
{
    public function __construct(protected SijilApi $api) {}

    /** Back to the page with a green message. */
    protected function done(string $message, ?string $route = null, array $params = []): RedirectResponse
    {
        return ($route ? redirect()->route($route, $params) : back())->with('status', $message);
    }

    /** Pass a file from the API (export, photo, attachment) on to the browser. */
    protected function passThrough(ApiResponse $file, bool $cache = false): Response
    {
        $headers = array_filter([
            'Content-Type' => $file->header('Content-Type') ?: 'application/octet-stream',
            'Content-Disposition' => $file->header('Content-Disposition') ?: null,
            'Cache-Control' => $cache ? 'private, max-age=3600' : 'no-store',
        ]);

        return response($file->body(), 200, $headers);
    }
}
