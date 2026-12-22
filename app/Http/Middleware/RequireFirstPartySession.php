<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireFirstPartySession
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken() !== null) {
            return ApiError::response($request, 403, 'forbidden', 'This endpoint requires a first-party browser session.');
        }

        return $next($request);
    }
}
