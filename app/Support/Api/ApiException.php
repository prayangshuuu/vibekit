<?php

namespace App\Support\Api;

use RuntimeException;

class ApiException extends RuntimeException
{
    /**
     * @param  array<string, array<int, string>>  $details
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly int $statusCode,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }

    public static function invalidJson(): self
    {
        return new self(400, 'invalid_json', 'Request body must be valid JSON.');
    }

    public static function ambiguousAuthentication(): self
    {
        return new self(
            400,
            'ambiguous_authentication',
            'Provide either a session cookie or a bearer token, not both.',
        );
    }

    public static function invalidCursor(string $message = 'The pagination cursor is invalid or expired.'): self
    {
        return new self(422, 'invalid_cursor', $message);
    }
}
