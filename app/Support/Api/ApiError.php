<?php

namespace App\Support\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ApiError
{
    /**
     * Build a standardized JSON error response matching API_SPEC.md.
     *
     * @param  array<string, array<int, string>>  $details
     * @param  array<string, string>  $headers
     */
    public static function response(
        Request $request,
        int $statusCode,
        string $code,
        string $message,
        array $details = [],
        array $headers = [],
    ): JsonResponse {
        $requestId = self::resolveRequestId($request);

        $payload = [
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $details === [] ? (object) [] : $details,
                'request_id' => $requestId,
            ],
        ];

        return response()->json($payload, $statusCode, array_merge($headers, [
            'X-Request-Id' => $requestId,
        ]));
    }

    public static function resolveRequestId(Request $request): string
    {
        $existing = $request->attributes->get('request_id');
        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $generated = (string) Str::ulid();
        $request->attributes->set('request_id', $generated);

        return $generated;
    }
}
