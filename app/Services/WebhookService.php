<?php

namespace App\Services;

use App\Jobs\DeliverWebhookJob;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookDeliveryAttempt;
use App\Models\WebhookEndpoint;
use App\Support\Api\ApiException;
use App\Support\Net\HostResolver;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WebhookService
{
    public const MAX_ATTEMPTS = 5;

    /**
     * Seconds to wait after each failed attempt, before jitter: about 1 minute, 10 minutes, 1 hour and 6 hours.
     */
    private const RETRY_DELAYS = [60, 600, 3_600, 21_600];

    /** With four waits of at most this long, every automatic attempt falls within 24 hours. */
    private const MAX_RETRY_DELAY = 21_600;

    /**
     * @var list<string>
     */
    public const EVENT_CATALOG = [
        'ticket.created',
        'ticket.replied',
        'ticket.closed',
        'referral.qualified',
        'referral.rewarded',
    ];

    public function __construct(
        private readonly AuditService $audit,
        private readonly HostResolver $resolver,
    ) {}

    /**
     * @return list<string>
     */
    public static function eventCatalog(): array
    {
        /** @var list<string> $events */
        $events = config('vibekit.webhooks.events', self::EVENT_CATALOG);

        return $events;
    }

    public function validateDestinationUrl(string $url): string
    {
        $this->resolveDestination($url);

        return trim($url);
    }

    /**
     * Validate a destination and return the exact public addresses a delivery may connect to.
     *
     * @return list<string>
     */
    private function resolveDestination(string $url): array
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            throw ValidationException::withMessages(['url' => ['Webhook URL must be a valid URL.']]);
        }

        if (strtolower((string) $parts['scheme']) !== 'https') {
            throw ValidationException::withMessages(['url' => ['Webhook URL must use HTTPS.']]);
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            throw ValidationException::withMessages(['url' => ['Webhook URL must use standard HTTPS port 443.']]);
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            throw ValidationException::withMessages(['url' => ['Webhook URL must not contain credentials or a fragment.']]);
        }

        $host = trim(strtolower((string) $parts['host']), '[]');
        if (
            $host === 'localhost'
            || str_ends_with($host, '.')
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
        ) {
            throw ValidationException::withMessages(['url' => ['Destination host is not permitted by egress policy.']]);
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (! HostResolver::isPublicIp($host)) {
                throw ValidationException::withMessages(['url' => ['Private or reserved IP destinations are not permitted.']]);
            }

            return [$host];
        }

        $resolvedIps = $this->resolver->resolve($host);
        if ($resolvedIps === [] && ! app()->runningUnitTests()) {
            throw ValidationException::withMessages(['url' => ['Destination host could not be resolved.']]);
        }

        foreach ($resolvedIps as $ip) {
            if (! HostResolver::isPublicIp($ip)) {
                throw ValidationException::withMessages(['url' => ['Destination host resolves to a private or reserved IP address.']]);
            }
        }

        return $resolvedIps;
    }

    /**
     * @param  list<string>  $events
     * @return array{endpoint: WebhookEndpoint, signing_secret: string}
     */
    public function createEndpoint(User $owner, string $url, array $events, bool $enabled = true): array
    {
        $cleanUrl = $this->validateDestinationUrl($url);
        $secret = 'whsec_'.bin2hex(random_bytes(24));

        $endpoint = WebhookEndpoint::query()->create([
            'user_id' => $owner->id,
            'url' => $cleanUrl,
            'subscribed_events' => array_values(array_unique($events)),
            'signing_secret_ciphertext' => Crypt::encryptString($secret),
            'enabled' => $enabled,
        ]);

        $this->audit->record(
            action: 'webhook.endpoint.created',
            outcome: 'success',
            actor: $owner,
            subjectType: 'webhook_endpoint',
            subjectId: (string) $endpoint->id,
        );

        return ['endpoint' => $endpoint, 'signing_secret' => $secret];
    }

    public function rotateSecret(User $owner, WebhookEndpoint $endpoint): string
    {
        $newSecret = 'whsec_'.bin2hex(random_bytes(24));

        $endpoint->forceFill([
            // Per ADR 004 the old key must be unavailable once rotated, so never retain it.
            'previous_secret_ciphertext' => null,
            'previous_secret_expires_at' => null,
            'signing_secret_ciphertext' => Crypt::encryptString($newSecret),
        ])->save();

        $this->audit->record(
            action: 'webhook.endpoint.secret_rotated',
            outcome: 'success',
            actor: $owner,
            subjectType: 'webhook_endpoint',
            subjectId: (string) $endpoint->id,
        );

        return $newSecret;
    }

    public function deleteEndpoint(User $owner, WebhookEndpoint $endpoint): void
    {
        DB::transaction(function () use ($owner, $endpoint): void {
            WebhookDelivery::query()
                ->where('endpoint_id', $endpoint->id)
                ->whereIn('status', ['pending', 'delivering'])
                ->update(['status' => 'cancelled']);

            $id = $endpoint->id;
            $endpoint->delete();

            $this->audit->record(
                action: 'webhook.endpoint.deleted',
                outcome: 'success',
                actor: $owner,
                subjectType: 'webhook_endpoint',
                subjectId: (string) $id,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function enqueueForOwner(User $owner, string $event, array $data, ?int $domainEventId = null): int
    {
        if (! $owner->isActive()) {
            return 0;
        }

        $endpoints = WebhookEndpoint::query()
            ->where('user_id', $owner->id)
            ->where('enabled', true)
            ->get();

        $enqueued = 0;
        foreach ($endpoints as $endpoint) {
            if (! in_array($event, $endpoint->subscribed_events, true)) {
                continue;
            }

            $deliveryUuid = (string) Str::uuid();
            $delivery = WebhookDelivery::query()->create([
                'delivery_uuid' => $deliveryUuid,
                'endpoint_id' => $endpoint->id,
                'user_id' => $owner->id,
                'domain_event_id' => $domainEventId,
                'event' => $event,
                'payload' => [
                    'id' => $deliveryUuid,
                    'type' => $event,
                    'version' => '1.0',
                    'occurred_at' => now()->toIso8601String(),
                    'data' => $data,
                ],
                'status' => 'pending',
                'attempt_count' => 0,
                'next_attempt_at' => now(),
            ]);

            DeliverWebhookJob::dispatch($delivery->id);
            $enqueued++;
        }

        return $enqueued;
    }

    public function deliver(WebhookDelivery $delivery): void
    {
        $leased = DB::transaction(function () use ($delivery): ?WebhookDelivery {
            /** @var WebhookDelivery|null $locked */
            $locked = WebhookDelivery::query()->with(['endpoint', 'user'])->whereKey($delivery->id)->lockForUpdate()->first();
            if ($locked === null) {
                return null;
            }

            if (! in_array($locked->status, ['pending', 'delivering'], true)) {
                return null;
            }

            if ($locked->leased_until !== null && $locked->leased_until->isFuture()) {
                return null;
            }

            $endpoint = $locked->endpoint;
            $user = $locked->user;

            if ($endpoint === null || ! $endpoint->enabled || $user === null || ! $user->isActive()) {
                $locked->forceFill(['status' => 'cancelled'])->save();

                return null;
            }

            $locked->forceFill([
                'status' => 'delivering',
                'leased_until' => now()->addSeconds(30),
            ])->save();

            return $locked;
        });

        if ($leased === null || $leased->endpoint === null) {
            return;
        }

        $endpoint = $leased->endpoint;
        $attemptNumber = $leased->attempt_count + 1;
        $start = hrtime(true);

        try {
            // Connect only to the address validated here; resolving again would allow DNS rebinding.
            $ips = $this->resolveDestination($endpoint->url);

            $parsedHost = trim(strtolower((string) parse_url($endpoint->url, PHP_URL_HOST)), '[]');
            $curlOptions = [];
            if ($parsedHost !== '' && filter_var($parsedHost, FILTER_VALIDATE_IP) === false) {
                if ($ips !== []) {
                    $address = str_contains($ips[0], ':') ? "[{$ips[0]}]" : $ips[0];
                    $curlOptions = [CURLOPT_RESOLVE => ["{$parsedHost}:443:{$address}"]];
                }
            }

            $rawBody = (string) json_encode($leased->payload, JSON_THROW_ON_ERROR);
            $timestamp = (string) time();
            $secret = Crypt::decryptString($endpoint->signing_secret_ciphertext);
            $signature = 'v1='.hash_hmac('sha256', "{$leased->delivery_uuid}.{$timestamp}.{$rawBody}", $secret);

            $response = Http::timeout(10)
                ->withoutRedirecting()
                ->withOptions($curlOptions !== [] ? ['curl' => $curlOptions] : [])
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Webhook-Id' => $leased->delivery_uuid,
                    'Webhook-Timestamp' => $timestamp,
                    'Webhook-Signature' => $signature,
                ])
                ->withBody($rawBody, 'application/json')
                ->post($endpoint->url);

            $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);
            $succeeded = $response->successful();

            WebhookDeliveryAttempt::query()->create([
                'delivery_id' => $leased->id,
                'number' => $attemptNumber,
                'status' => $succeeded ? 'succeeded' : 'failed',
                'http_status' => $response->status(),
                'duration_ms' => $durationMs,
                'error_message' => $succeeded ? null : 'HTTP '.$response->status(),
                'attempted_at' => now(),
            ]);

            $this->finalizeAttempt(
                $leased,
                $attemptNumber,
                $succeeded,
                retryable: $response->serverError() || in_array($response->status(), [408, 425, 429], true),
                retryAfter: $this->retryAfterSeconds($response->header('Retry-After')),
            );
        } catch (\Throwable $e) {
            $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);

            WebhookDeliveryAttempt::query()->create([
                'delivery_id' => $leased->id,
                'number' => $attemptNumber,
                'status' => 'failed',
                'http_status' => null,
                'duration_ms' => $durationMs,
                'error_message' => $e instanceof ValidationException ? 'destination_rejected' : class_basename($e),
                'attempted_at' => now(),
            ]);

            $this->finalizeAttempt($leased, $attemptNumber, false);
        }
    }

    public function retry(User $owner, WebhookDelivery $delivery): WebhookDelivery
    {
        $refreshed = DB::transaction(function () use ($delivery): WebhookDelivery {
            $locked = WebhookDelivery::query()
                ->with('endpoint')
                ->whereKey($delivery->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'failed') {
                throw new ApiException(409, 'invalid_delivery_state', 'Only failed deliveries can be retried.');
            }

            if ($locked->endpoint === null || ! $locked->endpoint->enabled) {
                throw new ApiException(409, 'endpoint_disabled', 'Cannot retry delivery for a disabled endpoint.');
            }

            $locked->forceFill([
                'status' => 'pending',
                'next_attempt_at' => now(),
                'leased_until' => null,
            ])->save();

            return $locked;
        });

        DeliverWebhookJob::dispatch($refreshed->id);

        $this->audit->record(
            action: 'webhook.delivery.retried',
            outcome: 'success',
            actor: $owner,
            subjectType: 'webhook_delivery',
            subjectId: (string) $refreshed->id,
        );

        return $refreshed->refresh();
    }

    /**
     * Recover deliveries whose worker died mid-attempt or whose queue job was lost.
     */
    public function recoverStale(): int
    {
        $recovered = 0;

        $abandoned = WebhookDelivery::query()
            ->where('status', 'delivering')
            ->where('leased_until', '<', now()->subMinute())
            ->limit(500)
            ->pluck('id');

        foreach ($abandoned as $id) {
            $recovered += DB::transaction(function () use ($id): int {
                $delivery = WebhookDelivery::query()->whereKey($id)->lockForUpdate()->first();
                if (
                    $delivery === null
                    || $delivery->status !== 'delivering'
                    || $delivery->leased_until === null
                    || $delivery->leased_until->gte(now()->subMinute())
                ) {
                    return 0;
                }

                $attemptNumber = $delivery->attempt_count + 1;
                WebhookDeliveryAttempt::query()->create([
                    'delivery_id' => $delivery->id,
                    'number' => $attemptNumber,
                    'status' => 'failed',
                    'http_status' => null,
                    'duration_ms' => 0,
                    'error_message' => 'worker_terminated',
                    'attempted_at' => now(),
                ]);
                $this->finalizeAttempt($delivery, $attemptNumber, false);

                return 1;
            });
        }

        $lost = WebhookDelivery::query()
            ->where('status', 'pending')
            ->where('next_attempt_at', '<', now()->subMinutes(5))
            ->limit(500)
            ->pluck('id');

        foreach ($lost as $id) {
            $claimed = WebhookDelivery::query()
                ->whereKey($id)
                ->where('status', 'pending')
                ->where('next_attempt_at', '<', now()->subMinutes(5))
                ->update(['next_attempt_at' => now()]);

            if ($claimed === 1) {
                DeliverWebhookJob::dispatch((int) $id);
                $recovered++;
            }
        }

        return $recovered;
    }

    private function retryDelay(int $attemptNumber, int $retryAfter): int
    {
        $base = self::RETRY_DELAYS[$attemptNumber - 1] ?? self::MAX_RETRY_DELAY;
        // Up to 20% either way, so deliveries that failed together do not all come back together.
        $jittered = (int) round($base * random_int(80, 120) / 100);

        return min(self::MAX_RETRY_DELAY, max($jittered, $retryAfter));
    }

    /** Retry-After is either a number of seconds or an HTTP date. */
    private function retryAfterSeconds(string $header): int
    {
        $header = trim($header);
        if (ctype_digit($header)) {
            return min((int) $header, self::MAX_RETRY_DELAY);
        }

        $time = $header === '' ? false : strtotime($header);

        return $time === false ? 0 : min(max(0, $time - now()->getTimestamp()), self::MAX_RETRY_DELAY);
    }

    private function finalizeAttempt(
        WebhookDelivery $delivery,
        int $attemptNumber,
        bool $succeeded,
        bool $retryable = true,
        int $retryAfter = 0,
    ): void {
        if ($succeeded) {
            $delivery->forceFill([
                'status' => 'succeeded',
                'attempt_count' => $attemptNumber,
                'last_attempt_at' => now(),
                'next_attempt_at' => null,
                'leased_until' => null,
            ])->save();

            return;
        }

        // More than MAX_ATTEMPTS would run past the 24 hours that receivers are promised.
        $maxAttempts = min(self::MAX_ATTEMPTS, max(1, (int) config('vibekit.webhooks.max_attempts', self::MAX_ATTEMPTS)));
        if ($retryable && $attemptNumber < $maxAttempts) {
            $nextAttemptAt = now()->addSeconds($this->retryDelay($attemptNumber, $retryAfter));
            $delivery->forceFill([
                'status' => 'pending',
                'attempt_count' => $attemptNumber,
                'last_attempt_at' => now(),
                'next_attempt_at' => $nextAttemptAt,
                'leased_until' => null,
            ])->save();

            DeliverWebhookJob::dispatch($delivery->id)->delay($nextAttemptAt);

            return;
        }

        $delivery->forceFill([
            'status' => 'failed',
            'attempt_count' => $attemptNumber,
            'last_attempt_at' => now(),
            'next_attempt_at' => null,
            'leased_until' => null,
        ])->save();
    }
}
