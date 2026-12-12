<?php

namespace App\Services;

use App\Exceptions\PeearnsApiException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class PeearnsService
{
    private const TOKEN_CACHE_KEY = 'peearns:access_token';

    /**
     * Exchange API key and secret for a cached Peearns access token.
     *
     * @throws PeearnsApiException
     */
    public function getAccessToken(bool $forceRefresh = false): string
    {
        if (! $forceRefresh) {
            $cached = Cache::get(self::TOKEN_CACHE_KEY);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $apiKey = (string) config('services.peearns.api_key');
        $apiSecret = (string) config('services.peearns.api_secret');

        if ($apiKey === '' || $apiSecret === '') {
            throw new PeearnsApiException(
                'Peearns API credentials are not configured.',
                503
            );
        }

        $response = $this->baseClient()
            ->post('/auth/token', [
                'api_key' => $apiKey,
                'api_secret' => $apiSecret,
            ]);

        $json = $response->json() ?? [];

        if ($response->failed() || ($json['status'] ?? null) !== '00' || empty($json['data']['access_token'])) {
            throw new PeearnsApiException(
                (string) ($json['message'] ?? 'Unable to authenticate with Peearns API.'),
                $this->mapUpstreamHttpStatus($response->status()),
                is_array($json['errors'] ?? null) ? $json['errors'] : [],
                isset($json['status']) ? (string) $json['status'] : null,
            );
        }

        $token = (string) $json['data']['access_token'];
        $expiresAt = (int) ($json['data']['expires_at'] ?? (time() + 3600));
        $ttlSeconds = max(60, ($expiresAt - time()) - 60);

        Cache::put(self::TOKEN_CACHE_KEY, $token, $ttlSeconds);

        return $token;
    }

    /**
     * Fetch active institutions and pickup/drop-off locations (cached for 30 minutes).
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws PeearnsApiException
     */
    public function getLocations(?string $type = null, ?string $userType = null, bool $fresh = false): array
    {
        $cacheKey = sprintf('peearns:locations:%s:%s', $type ?? 'all', $userType ?? 'all');

        if ($fresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, now()->addMinutes(30), function () use ($type, $userType): array {
            $query = array_filter([
                'type' => $type,
                'user_type' => $userType,
            ], fn ($v): bool => $v !== null && $v !== '');

            $json = $this->callJson('get', '/utils/locations', ['query' => $query]);
            $institutions = is_array($json['data'] ?? null) ? $json['data'] : [];

            return array_values(array_map(function (array $institution): array {
                $locations = is_array($institution['locations'] ?? null) ? $institution['locations'] : [];
                $institution['locations'] = array_values(array_filter(
                    $locations,
                    fn (array $loc): bool => (int) ($loc['status'] ?? 0) === 1
                ));

                return $institution;
            }, $institutions));
        });
    }

    /**
     * Get a delivery quote between two Peearns location IDs.
     *
     * @return array<string, mixed>
     *
     * @throws PeearnsApiException
     */
    public function getQuote(int $fromLocationId, int $toLocationId, ?float $serviceAmount = null): array
    {
        $body = [
            'from_location' => $fromLocationId,
            'to_location' => $toLocationId,
        ];

        if ($serviceAmount !== null) {
            $body['service_amount'] = $serviceAmount;
        }

        $json = $this->callJson('post', '/errand-quote', ['json' => $body]);

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /**
     * Create a new Peearns errand.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws PeearnsApiException
     */
    public function createErrand(array $payload): array
    {
        $json = $this->callJson('post', '/create-errand', ['json' => $payload]);

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /**
     * Retrieve full details for an errand using its public errand_id.
     *
     * @return array<string, mixed>
     *
     * @throws PeearnsApiException
     */
    public function getErrandDetails(string $errandId): array
    {
        $json = $this->callJson('get', "/errands/{$errandId}");

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /**
     * Update an errand status (ongoing or canceled).
     *
     * @return array<string, mixed>
     *
     * @throws PeearnsApiException
     */
    public function updateErrandStatus(string $errandId, string $status): array
    {
        $json = $this->callJson('put', "/errands/{$errandId}/update-status", [
            'json' => ['status' => $status],
        ]);

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /**
     * Assign or reject a runner request on an errand.
     *
     * @return array<string, mixed>
     *
     * @throws PeearnsApiException
     */
    public function updateRunnerOnErrand(string $errandId, int $requestId, string $status): array
    {
        $json = $this->callJson('put', "/errands/{$errandId}/update-runner", [
            'json' => [
                'request_id' => $requestId,
                'status' => $status,
            ],
        ]);

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /**
     * Add additional funds to an active errand.
     *
     * @return array<string, mixed>
     *
     * @throws PeearnsApiException
     */
    public function topupErrand(string $errandId, float $amount, ?string $callbackUrl = null): array
    {
        $body = ['amount' => $amount];
        if ($callbackUrl !== null && $callbackUrl !== '') {
            $body['callback_url'] = $callbackUrl;
        }

        $json = $this->callJson('post', "/errands/{$errandId}/topup", ['json' => $body]);

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /**
     * Verify a Peearns payment transaction by reference.
     *
     * @return array<string, mixed>
     *
     * @throws PeearnsApiException
     */
    public function verifyPayment(string $reference): array
    {
        $json = $this->callJson('post', "/verify-transaction/{$reference}");

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /**
     * Load chat channel and message history between the business and a runner on an errand.
     *
     * @return array<string, mixed>
     *
     * @throws PeearnsApiException
     */
    public function loadConversations(string $errandId, int $runnerId): array
    {
        $json = $this->callJson('get', "/errands/{$errandId}/load-conversations/{$runnerId}");

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /**
     * Send a text message and/or attachment to a runner on an errand.
     *
     * @return array<string, mixed>
     *
     * @throws PeearnsApiException
     */
    public function sendChat(
        string $errandId,
        int $runnerId,
        ?string $message = null,
        ?UploadedFile $attachment = null,
        ?int $repliedTo = null
    ): array {
        $multipart = [];

        if ($message !== null && $message !== '') {
            $multipart[] = ['name' => 'message', 'contents' => $message];
        }
        if ($repliedTo !== null) {
            $multipart[] = ['name' => 'replied_to', 'contents' => (string) $repliedTo];
        }
        if ($attachment !== null) {
            $multipart[] = [
                'name' => 'attachment',
                'contents' => fopen($attachment->getRealPath(), 'r'),
                'filename' => $attachment->getClientOriginalName(),
            ];
        }

        $json = $this->callJson('post', "/errands/{$errandId}/send-chat/{$runnerId}", [
            'multipart' => $multipart,
        ]);

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /**
     * Delete a chat message from the conversation.
     *
     * @return array<string, mixed>
     *
     * @throws PeearnsApiException
     */
    public function deleteChat(string $errandId, int $runnerId, int $messageId): array
    {
        $json = $this->callJson('delete', "/errands/{$errandId}/delete-chat/{$runnerId}", [
            'json' => ['message_id' => $messageId],
        ]);

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /**
     * Fetch a base64 image attachment data URI for a chat message.
     *
     * @throws PeearnsApiException
     */
    public function getImageAttachment(string $errandId, int $messageId): string
    {
        $json = $this->callJson('get', "/errands/{$errandId}/get-image-attachment", [
            'json' => ['message_id' => $messageId],
        ]);

        return (string) ($json['data'] ?? '');
    }

    /**
     * Download a raw attachment file from a chat message.
     *
     * @throws PeearnsApiException
     */
    public function downloadAttachment(string $errandId, int $messageId): Response
    {
        $response = $this->sendWithRetry('get', "/errands/{$errandId}/download-attachment", [
            'json' => ['message_id' => $messageId],
        ]);

        if ($response->failed()) {
            $json = $response->json() ?? [];
            throw new PeearnsApiException(
                (string) ($json['message'] ?? 'Unable to download attachment from Peearns.'),
                $this->mapUpstreamHttpStatus($response->status()),
                is_array($json['errors'] ?? null) ? $json['errors'] : []
            );
        }

        return $response;
    }

    /**
     * Verify an incoming Peearns webhook X-Signature using HMAC-SHA256 on raw body bytes.
     */
    public function verifyWebhookSignature(string $rawBody, ?string $signature): bool
    {
        $secret = (string) (config('services.peearns.webhook_secret') ?: config('services.peearns.api_secret'));

        if ($secret === '' || $signature === null || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * Execute an authenticated Peearns JSON API call and validate the application status envelope.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     *
     * @throws PeearnsApiException
     */
    private function callJson(string $method, string $path, array $options = []): array
    {
        $response = $this->sendWithRetry($method, $path, $options);
        $json = $response->json();

        if (! is_array($json)) {
            throw new PeearnsApiException(
                'Unexpected non-JSON response from Peearns API.',
                $this->mapUpstreamHttpStatus($response->status())
            );
        }

        if ($response->failed() || ($json['status'] ?? null) !== '00') {
            $httpCode = $response->status() >= 400
                ? $this->mapUpstreamHttpStatus($response->status())
                : 422;
            throw new PeearnsApiException(
                (string) ($json['message'] ?? 'Peearns API request failed.'),
                $httpCode,
                is_array($json['errors'] ?? null) ? $json['errors'] : [],
                isset($json['status']) ? (string) $json['status'] : null,
            );
        }

        return $json;
    }

    /**
     * Send an HTTP request with automatic single token refresh on HTTP 401.
     *
     * @param  array<string, mixed>  $options
     */
    private function sendWithRetry(string $method, string $path, array $options = []): Response
    {
        $token = $this->getAccessToken();
        $response = $this->authorizedClient($token)->send(strtoupper($method), ltrim($path, '/'), $options);

        if ($response->status() === 401) {
            $token = $this->getAccessToken(forceRefresh: true);
            $response = $this->authorizedClient($token)->send(strtoupper($method), ltrim($path, '/'), $options);
        }

        return $response;
    }

    /**
     * Build an unauthenticated HTTP client for Peearns.
     */
    private function baseClient(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.peearns.base_url'), '/'))
            ->acceptJson()
            ->timeout((int) config('services.peearns.timeout', 15));
    }

    /**
     * Build a Bearer-authenticated HTTP client for Peearns.
     */
    private function authorizedClient(string $token): PendingRequest
    {
        return $this->baseClient()->withToken($token);
    }

    /**
     * Never forward Peearns 401/403 status codes to our API consumers as local Sanctum auth failures.
     */
    private function mapUpstreamHttpStatus(int $upstreamStatus): int
    {
        if ($upstreamStatus < 400 || $upstreamStatus === 401 || $upstreamStatus === 403 || $upstreamStatus >= 500) {
            return 502;
        }

        return $upstreamStatus;
    }
}
