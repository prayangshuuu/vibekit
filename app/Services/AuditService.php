<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\User;
use App\Support\Api\ApiError;
use Illuminate\Support\Str;

class AuditService
{
    /**
     * Sensitive key substrings that must always be redacted in audit metadata.
     *
     * @var list<string>
     */
    private const REDACTED_KEYS = [
        'password',
        'token',
        'secret',
        'otp',
        'recovery_code',
        'authorization',
        'cookie',
        'api_key',
        'ciphertext',
        'private_key',
        'credential',
    ];

    /**
     * Record an immutable, redacted audit event.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $action,
        string $outcome = 'success',
        ?User $actor = null,
        ?string $subjectType = null,
        ?string $subjectId = null,
        ?string $reason = null,
        array $metadata = [],
    ): AuditEvent {
        $requestId = app()->bound('request')
            ? ApiError::resolveRequestId(request())
            : null;

        return AuditEvent::query()->create([
            'actor_id' => $actor?->id,
            'actor_ref' => $actor !== null ? "user:{$actor->id}" : 'system',
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'action' => $action,
            'outcome' => $outcome,
            'reason' => $reason !== null ? Str::limit($reason, 1000, '') : null,
            'occurred_at' => now(),
            'request_id' => $requestId,
            'metadata' => $this->redact($metadata),
        ]);
    }

    /**
     * Recursively redact sensitive keys from audit metadata.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public function redact(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $normalizedKey = is_string($key) ? strtolower($key) : '';

            if ($normalizedKey !== '' && $this->isSensitiveKey($normalizedKey)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            $sanitized[$key] = is_array($value) ? $this->redact($value) : $value;
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $key): bool
    {
        foreach (self::REDACTED_KEYS as $needle) {
            if (str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }
}
