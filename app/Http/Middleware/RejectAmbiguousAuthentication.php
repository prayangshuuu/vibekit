<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RejectAmbiguousAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $hasBearer = $request->bearerToken() !== null
            || str_starts_with((string) $request->header('Authorization', ''), 'Bearer ');

        $hasSession = Auth::guard('web')->check();

        if ($hasBearer && $hasSession) {
            throw ApiException::ambiguousAuthentication();
        }

        return $next($request);
    }
}
