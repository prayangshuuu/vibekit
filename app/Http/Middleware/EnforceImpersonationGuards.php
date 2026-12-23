<?php

namespace App\Http\Middleware;

use App\Services\ImpersonationService;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceImpersonationGuards
{
    public function __construct(private readonly ImpersonationService $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        $session = $this->impersonation->activeForRequest($request);
        if ($session === null) {
            return $next($request);
        }

        $request->attributes->set('impersonation.session', $session);
        $request->attributes->set('impersonation.real_actor', $session->admin);
        $request->attributes->set('impersonation.effective_actor', $session->targetUser);

        $path = trim($request->path(), '/');

        if ($request->isMethod('POST') && ($path === 'impersonation/exit' || $path === 'logout')) {
            if ($path === 'logout') {
                $this->impersonation->end($request, 'logout');
            }

            return $next($request);
        }

        if ($session->targetUser !== null) {
            Auth::guard('web')->setUser($session->targetUser);
        }

        if ($request->is('api/v1/*')) {
            throw new ApiException(403, 'impersonation_forbidden', 'API v1 access is disabled during impersonation.');
        }

        if (! $request->isMethodSafe()) {
            abort(403, 'Impersonation is strictly read-only.');
        }

        if (
            str_starts_with($path, 'sudo')
            || str_starts_with($path, 'security')
            || str_starts_with($path, 'settings/password')
            || str_starts_with($path, 'admin')
        ) {
            abort(403, 'Sensitive routes are blocked during impersonation.');
        }

        return $next($request);
    }
}
