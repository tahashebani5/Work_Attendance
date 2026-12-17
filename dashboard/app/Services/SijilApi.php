<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

/**
 * The only way the dashboard reads or changes data: the backend's admin REST API
 * (/api/v1/admin, Bearer token from the sign-in). The same backend and database serve the Flutter app,
 * so a change made here (approve a phone, a new shift…) is what the app sees on its next call.
 */
class SijilApi
{
    /** Bearer token of the signed-in admin, kept in the session. */
    public function token(): ?string
    {
        return session('api_token');
    }

    public function baseUrl(): string
    {
        return config('services.sijil_api.url').config('services.sijil_api.prefix');
    }

    private function http(): PendingRequest
    {
        $http = Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->withHeaders(['Accept-Language' => config('services.sijil_api.language', 'ar')])
            ->timeout(config('services.sijil_api.timeout', 20))
            ->connectTimeout(5);

        return $this->token() ? $http->withToken($this->token()) : $http;
    }

    /** Sign in: returns ['token', 'expires_at', 'user']. */
    public function login(string $email, string $password, bool $remember): array
    {
        return $this->send(fn () => Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->withHeaders(['Accept-Language' => config('services.sijil_api.language', 'ar')])
            ->timeout(config('services.sijil_api.timeout', 20))
            ->connectTimeout(5)
            ->post('auth/login', ['email' => $email, 'password' => $password, 'remember' => $remember]));
    }

    public function get(string $path, array $query = []): array
    {
        return $this->send(fn () => $this->http()->get($path, $this->clean($query)));
    }

    /**
     * POST as JSON, or as multipart when $files has uploads (e.g. ['face_photo' => UploadedFile]).
     *
     * @param  array<string, UploadedFile|null>  $files
     */
    public function post(string $path, array $data = [], array $files = []): array
    {
        $files = array_filter($files);

        if ($files === []) {
            return $this->send(fn () => $this->http()->post($path, $data));
        }

        return $this->send(function () use ($path, $data, $files) {
            $http = $this->http()->asMultipart();
            foreach ($files as $name => $file) {
                $http = $http->attach($name, fopen($file->getRealPath(), 'r'), $file->getClientOriginalName());
            }

            // Multipart fields are text: booleans as 1/0, empty values as "" (the API reads "" as null).
            $fields = collect($data)->map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : ($v ?? ''))->all();

            return $http->post($path, $fields);
        });
    }

    public function put(string $path, array $data = []): array
    {
        return $this->send(fn () => $this->http()->put($path, $data));
    }

    public function delete(string $path): array
    {
        return $this->send(fn () => $this->http()->delete($path));
    }

    /** A file from the API (photo, attachment, Excel/PDF export), passed through as-is. */
    public function raw(string $path, array $query = []): Response
    {
        $response = $this->call(fn () => $this->http()->withHeaders(['Accept' => '*/*'])->timeout(120)->get($path, $this->clean($query)));

        if ($response->failed()) {
            $this->fail($response);
        }

        return $response;
    }

    private function send(callable $request): array
    {
        $response = $this->call($request);

        if ($response->failed()) {
            $this->fail($response);
        }

        return $response->json() ?? [];
    }

    private function call(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $e) {
            report($e);

            throw new ApiException(0, 'تعذّر الاتصال بخادم النظام ('.config('services.sijil_api.url').'). تأكد أن الخادم (backend) يعمل ثم أعد المحاولة.');
        }
    }

    private function fail(Response $response): never
    {
        $json = $response->json() ?? [];
        $message = is_array($json) && isset($json['message']) ? (string) $json['message'] : '';

        throw new ApiException(
            $response->status(),
            $message !== '' ? $message : match ($response->status()) {
                401 => 'انتهت الجلسة.',
                403 => 'ليست لديك صلاحية لهذا الإجراء.',
                404 => 'العنصر المطلوب غير موجود.',
                429 => 'محاولات كثيرة، انتظر دقيقة ثم أعد المحاولة.',
                default => 'حدث خطأ في الخادم (رمز '.$response->status().').',
            },
            is_array($json['errors'] ?? null) ? $json['errors'] : [],
            is_array($json) ? ($json['code'] ?? null) : null,
        );
    }

    /** Drop empty filters from a query string. */
    private function clean(array $query): array
    {
        return array_filter($query, fn ($v) => $v !== null && $v !== '');
    }
}
