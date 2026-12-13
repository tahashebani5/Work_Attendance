<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Compares a selfie with the employee's reference photo and returns a similarity score (0–100).
 *
 * Drivers (FACE_MATCH_DRIVER in .env):
 *  - none         face matching is off (default)
 *  - rekognition  AWS Rekognition CompareFaces (AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, AWS_DEFAULT_REGION)
 *  - http         your own service (FACE_MATCH_URL): receives "reference" and "selfie" image files,
 *                 answers JSON {"score": 0-100}
 */
class FaceMatcher
{
    public function enabled(): bool
    {
        return in_array(config('attendance.face_match.driver'), ['rekognition', 'http'], true);
    }

    public function threshold(): float
    {
        return (float) config('attendance.face_match.threshold');
    }

    /** Score for two stored photos, or null when matching is off or failed. */
    public function compare(?string $referencePath, ?string $selfiePath): ?float
    {
        if (! $this->enabled() || ! $referencePath || ! $selfiePath) {
            return null;
        }

        $disk = Storage::disk(config('attendance.selfie_disk'));
        if (! $disk->exists($referencePath) || ! $disk->exists($selfiePath)) {
            return null;
        }

        try {
            return match (config('attendance.face_match.driver')) {
                'rekognition' => $this->rekognition($disk->get($referencePath), $disk->get($selfiePath)),
                'http' => $this->http($disk->get($referencePath), $disk->get($selfiePath)),
            };
        } catch (Throwable $e) {
            Log::warning('Face matching failed: '.$e->getMessage());

            return null;
        }
    }

    /** Runs after the response is sent, so the phone does not wait for the face check. */
    public function scoreLater(?string $referencePath, ?string $selfiePath, callable $save): void
    {
        if (! $this->enabled() || ! $referencePath || ! $selfiePath) {
            return;
        }

        dispatch(function () use ($referencePath, $selfiePath, $save) {
            $score = app(self::class)->compare($referencePath, $selfiePath);
            if ($score !== null) {
                $save(round($score, 1));
            }
        })->afterResponse();
    }

    private function http(string $reference, string $selfie): ?float
    {
        $response = Http::timeout(20)
            ->withToken((string) config('attendance.face_match.http_token'))
            ->attach('reference', $reference, 'reference.jpg')
            ->attach('selfie', $selfie, 'selfie.jpg')
            ->post((string) config('attendance.face_match.http_url'))
            ->throw();

        $score = $response->json('score');

        return is_numeric($score) ? (float) $score : null;
    }

    private function rekognition(string $reference, string $selfie): ?float
    {
        $region = (string) config('attendance.face_match.aws_region');
        $host = "rekognition.{$region}.amazonaws.com";
        $body = json_encode([
            'SourceImage' => ['Bytes' => base64_encode($reference)],
            'TargetImage' => ['Bytes' => base64_encode($selfie)],
            'SimilarityThreshold' => 0,
        ]);

        $headers = $this->signAws($host, $region, 'rekognition', 'RekognitionService.CompareFaces', $body);
        $response = Http::timeout(20)->withHeaders($headers)->withBody($body, 'application/x-amz-json-1.1')->post("https://{$host}/");

        if ($response->status() === 400 && str_contains($response->body(), 'InvalidParameterException')) {
            return 0.0; // no face found in one of the photos
        }

        $response->throw();

        return (float) collect($response->json('FaceMatches', []))->max('Similarity');
    }

    /** AWS Signature Version 4 headers for a JSON POST to "/". */
    private function signAws(string $host, string $region, string $service, string $target, string $body): array
    {
        $key = (string) config('attendance.face_match.aws_key');
        $secret = (string) config('attendance.face_match.aws_secret');
        $amzDate = gmdate('Ymd\THis\Z');
        $date = substr($amzDate, 0, 8);
        $contentType = 'application/x-amz-json-1.1';
        $payloadHash = hash('sha256', $body);

        $canonicalHeaders = "content-type:{$contentType}\nhost:{$host}\nx-amz-date:{$amzDate}\nx-amz-target:{$target}\n";
        $signedHeaders = 'content-type;host;x-amz-date;x-amz-target';
        $canonicalRequest = "POST\n/\n\n{$canonicalHeaders}\n{$signedHeaders}\n{$payloadHash}";
        $scope = "{$date}/{$region}/{$service}/aws4_request";
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$scope}\n".hash('sha256', $canonicalRequest);

        $signingKey = hash_hmac('sha256', 'aws4_request',
            hash_hmac('sha256', $service, hash_hmac('sha256', $region, hash_hmac('sha256', $date, 'AWS4'.$secret, true), true), true), true);
        $signature = hash_hmac('sha256', $stringToSign, $signingKey);

        return [
            'X-Amz-Date' => $amzDate,
            'X-Amz-Target' => $target,
            'Authorization' => "AWS4-HMAC-SHA256 Credential={$key}/{$scope}, SignedHeaders={$signedHeaders}, Signature={$signature}",
        ];
    }
}
