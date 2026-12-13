<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends push notifications through Firebase Cloud Messaging (HTTP v1 API).
 * Needs the Firebase service-account JSON file (FIREBASE_CREDENTIALS in .env).
 * When the file is missing, notifications are only written to the log, so the
 * rest of the system keeps working during development.
 */
class PushNotifier
{
    /**
     * Saves the notification in the employee's notification list, then pushes it to their phones.
     * $data['type'] says what it is about; the rest of $data lets the app show it in its own language.
     */
    public function toUser(User $user, string $title, string $body, array $data = []): AppNotification
    {
        $notification = $user->appNotifications()->create([
            'type' => $data['type'] ?? 'info',
            'title' => $title,
            'body' => $body,
            'data' => Arr::except($data, 'type') ?: null,
            'announcement_id' => $data['announcement_id'] ?? null,
        ]);

        foreach ($user->pushTokens() as $token) {
            $this->send($token, $title, $body, $data + ['notification_id' => $notification->id]);
        }

        return $notification;
    }

    public function send(string $token, string $title, string $body, array $data = []): bool
    {
        $credentials = $this->credentials();

        if ($credentials === null) {
            Log::info('[push:disabled] '.$title.' - '.$body, $data);

            return false;
        }

        try {
            $response = Http::withToken($this->accessToken($credentials))
                ->post("https://fcm.googleapis.com/v1/projects/{$credentials['project_id']}/messages:send", [
                    'message' => [
                        'token' => $token,
                        'notification' => ['title' => $title, 'body' => $body],
                        // FCM data values must be strings.
                        'data' => array_map('strval', $data),
                        'android' => [
                            'priority' => 'high',
                            'notification' => ['channel_id' => 'attendance_alerts', 'sound' => 'default'],
                        ],
                        'apns' => [
                            'headers' => ['apns-priority' => '10'],
                            'payload' => ['aps' => ['sound' => 'default']],
                        ],
                    ],
                ]);

            if ($response->failed()) {
                Log::warning('FCM send failed', ['status' => $response->status(), 'body' => $response->body()]);
            }

            return $response->successful();
        } catch (Throwable $e) {
            Log::error('FCM error: '.$e->getMessage());

            return false;
        }
    }

    private function credentials(): ?array
    {
        // On Railway: paste the whole service-account JSON into FIREBASE_CREDENTIALS_JSON.
        $inline = config('services.firebase.credentials_json');
        if ($inline) {
            $json = json_decode($inline, true);

            return isset($json['client_email'], $json['private_key'], $json['project_id']) ? $json : null;
        }

        $path = config('services.firebase.credentials');

        if (! $path) {
            return null;
        }

        $path = str_starts_with($path, '/') || preg_match('/^[A-Za-z]:\\\\/', $path) ? $path : base_path($path);

        if (! is_file($path)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);

        return isset($json['client_email'], $json['private_key'], $json['project_id']) ? $json : null;
    }

    /** OAuth2 access token from the service account (cached ~55 minutes). */
    private function accessToken(array $credentials): string
    {
        return Cache::remember('fcm_access_token', 3300, function () use ($credentials) {
            $now = time();
            $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->base64Url(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            openssl_sign("$header.$claims", $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256);
            $jwt = "$header.$claims.".$this->base64Url($signature);

            return Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ])->throw()->json('access_token');
        });
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
