<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureCurrentAuthRevision
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $sessionRevision = $request->hasSession() ? $request->session()->get('auth_revision') : null;
        $revisionMismatch = $sessionRevision !== null && (int) $sessionRevision !== (int) $user->auth_revision;

        if (! $user->isActive() || $revisionMismatch) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiError::response($request, 401, 'unauthenticated', 'Your session is no longer valid.');
            }

            return redirect('/login');
        }

        return $next($request);
    }
}
