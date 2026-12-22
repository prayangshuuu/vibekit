<?php

namespace App\Support\Api;

use Illuminate\Http\Request;

final class CursorToken
{
    /**
     * Build a deterministic context binding string for cursor validation.
     *
     * @param  array<string, mixed>  $filters
     */
    public static function buildContextKey(
        Request $request,
        array $filters,
        int $perPage,
        string $sort,
    ): string {
        $subject = $request->user()?->getAuthIdentifier();
        $subjectKey = $subject !== null ? 'user:'.$subject : 'anon';

        ksort($filters);

        $context = [
            'path' => $request->path(),
            'subject' => $subjectKey,
            'filters' => $filters,
            'per_page' => $perPage,
            'sort' => $sort,
        ];

        return hash('sha256', (string) json_encode($context, JSON_THROW_ON_ERROR));
    }

    /**
     * Encode a signed cursor token bound to the current query context.
     *
     * @param  array<string, scalar>  $values
     */
    public static function encode(array $values, string $contextKey): string
    {
        $payload = [
            'v' => $values,
            'c' => $contextKey,
        ];

        $encodedPayload = self::base64UrlEncode((string) json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = hash_hmac('sha256', $encodedPayload, self::signingKey());

        return $encodedPayload.'.'.$signature;
    }

    /**
     * Decode and verify a signed cursor token against the expected query context.
     *
     * @return array<string, scalar>
     */
    public static function decode(string $cursor, string $expectedContextKey): array
    {
        $parts = explode('.', $cursor, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw ApiException::invalidCursor();
        }

        [$encodedPayload, $signature] = $parts;
        $expectedSignature = hash_hmac('sha256', $encodedPayload, self::signingKey());

        if (! hash_equals($expectedSignature, $signature)) {
            throw ApiException::invalidCursor();
        }

        $json = self::base64UrlDecode($encodedPayload);
        if ($json === null) {
            throw ApiException::invalidCursor();
        }

        $decoded = json_decode($json, true);
        if (! is_array($decoded) || ! isset($decoded['v'], $decoded['c']) || ! is_array($decoded['v']) || ! is_string($decoded['c'])) {
            throw ApiException::invalidCursor();
        }

        if (! hash_equals($expectedContextKey, $decoded['c'])) {
            throw ApiException::invalidCursor();
        }

        /** @var array<string, scalar> $values */
        $values = $decoded['v'];

        return $values;
    }

    private static function signingKey(): string
    {
        return (string) config('app.key');
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): ?string
    {
        $padded = str_pad(strtr($value, '-_', '+/'), strlen($value) % 4 === 0 ? strlen($value) : strlen($value) + 4 - (strlen($value) % 4), '=');
        $decoded = base64_decode($padded, true);

        return $decoded === false ? null : $decoded;
    }
}
