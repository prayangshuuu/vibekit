<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $effectiveUser = $request->attributes->get('impersonation.effective_actor');
        $user = $effectiveUser instanceof User ? $effectiveUser : $request->user();

        if (! $user instanceof User || ! $user->isActive() || $user->role !== $role) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiError::response($request, 403, 'forbidden', 'You do not have permission to access this resource.');
            }

            abort(403);
        }

        return $next($request);
    }
}
