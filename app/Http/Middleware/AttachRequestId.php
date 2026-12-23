<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AttachRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = $request->header('X-Request-Id');
        $requestId = is_string($incoming) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $incoming) === 1
            ? $incoming
            : (string) Str::ulid();

        $request->attributes->set('request_id', $requestId);
        // Laravel adds this to every log entry, including those from jobs this request queues.
        Context::add('request_id', $requestId);

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        // Inertia follows redirects without saying where they ended, which app.tsx needs for pages outside the React app.
        if ($request->hasHeader('X-Inertia')) {
            $response->headers->set('X-Response-Path', '/'.ltrim($request->path(), '/'));
        }

        if ($request->is('api/v1/*') && ! $response->headers->has('Cache-Control')) {
            $response->headers->set('Cache-Control', 'no-store');
        }

        return $response;
    }
}
