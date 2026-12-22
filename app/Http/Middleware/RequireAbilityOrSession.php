<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAbilityOrSession
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->isActive()) {
            throw new ApiException(403, 'account_unavailable', 'Your account is not active.');
        }

        if (! $user->hasVerifiedEmail()) {
            throw new ApiException(403, 'verification_required', 'Email verification is required.');
        }

        if ($request->bearerToken() !== null) {
            $token = $user->currentAccessToken();
            if ($token->expires_at !== null && $token->expires_at->isPast()) {
                throw new ApiException(401, 'unauthenticated', 'Token has expired.');
            }

            /** @var list<string> $abilities */
            $abilities = is_array($token->abilities) ? $token->abilities : [];
            if (! in_array($ability, $abilities, true)) {
                throw new ApiException(403, 'insufficient_scope', "Token lacks required '{$ability}' ability.");
            }
        }

        return $next($request);
    }
}
