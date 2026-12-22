<?php

namespace App\Services;

use App\Jobs\DeliverWebhookJob;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookDeliveryAttempt;
use App\Models\WebhookEndpoint;
use App\Support\Api\ApiException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WebhookService
{
    public const MAX_ATTEMPTS = 3;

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

    public function __construct(private readonly AuditService $audit) {}

    public function validateDestinationUrl(string $url): string
    {
        $trimmed = trim($url);
        $parts = parse_url($trimmed);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            throw ValidationException::withMessages(['url' => ['Webhook URL must be a valid URL.']]);
        }

        if (strtolower((string) $parts['scheme']) !== 'https') {
            throw ValidationException::withMessages(['url' => ['Webhook URL must use HTTPS.']]);
        }

        $host = strtolower((string) $parts['host']);
        if (
            $host === 'localhost'
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
        ) {
            throw ValidationException::withMessages(['url' => ['Destination host is not permitted by egress policy.']]);
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $isPublic = filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
            ) !== false;

            if (! $isPublic) {
                throw ValidationException::withMessages(['url' => ['Private or reserved IP destinations are not permitted.']]);
            }
        }

        return $trimmed;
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
            'previous_secret_ciphertext' => $endpoint->signing_secret_ciphertext,
            'previous_secret_expires_at' => now()->addHours(24),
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
            $this->validateDestinationUrl($endpoint->url);

            $rawBody = (string) json_encode($leased->payload, JSON_THROW_ON_ERROR);
            $timestamp = (string) time();
            $secret = Crypt::decryptString($endpoint->signing_secret_ciphertext);
            $signature = 'v1='.hash_hmac('sha256', "{$leased->delivery_uuid}.{$timestamp}.{$rawBody}", $secret);

            $response = Http::timeout(10)
                ->withoutRedirecting()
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
                'error_message' => $succeeded ? null : Str::limit($response->body(), 480, ''),
                'attempted_at' => now(),
            ]);

            $this->finalizeAttempt($leased, $attemptNumber, $succeeded);
        } catch (\Throwable $e) {
            $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);

            WebhookDeliveryAttempt::query()->create([
                'delivery_id' => $leased->id,
                'number' => $attemptNumber,
                'status' => 'failed',
                'http_status' => null,
                'duration_ms' => $durationMs,
                'error_message' => Str::limit($e->getMessage(), 480, ''),
                'attempted_at' => now(),
            ]);

            $this->finalizeAttempt($leased, $attemptNumber, false);
        }
    }

    public function retry(User $owner, WebhookDelivery $delivery): WebhookDelivery
    {
        if ($delivery->status !== 'failed') {
            throw new ApiException(409, 'invalid_delivery_state', 'Only failed deliveries can be retried.');
        }

        if ($delivery->endpoint === null || ! $delivery->endpoint->enabled) {
            throw new ApiException(409, 'endpoint_disabled', 'Cannot retry delivery for a disabled endpoint.');
        }

        $delivery->forceFill([
            'status' => 'pending',
            'next_attempt_at' => now(),
            'leased_until' => null,
        ])->save();

        DeliverWebhookJob::dispatch($delivery->id);

        $this->audit->record(
            action: 'webhook.delivery.retried',
            outcome: 'success',
            actor: $owner,
            subjectType: 'webhook_delivery',
            subjectId: (string) $delivery->id,
        );

        return $delivery->refresh();
    }

    private function finalizeAttempt(WebhookDelivery $delivery, int $attemptNumber, bool $succeeded): void
    {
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

        if ($attemptNumber < self::MAX_ATTEMPTS) {
            $delivery->forceFill([
                'status' => 'pending',
                'attempt_count' => $attemptNumber,
                'last_attempt_at' => now(),
                'next_attempt_at' => now()->addSeconds($attemptNumber * 30),
                'leased_until' => null,
            ])->save();

            DeliverWebhookJob::dispatch($delivery->id)->delay(now()->addSeconds($attemptNumber * 30));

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
