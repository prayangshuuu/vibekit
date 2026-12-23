<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\LegalService;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLegalAccepted
{
    public function __construct(private readonly LegalService $legal) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->attributes->get('impersonation.session') !== null) {
            return $next($request);
        }

        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        if ($this->isExempt($request)) {
            return $next($request);
        }

        if (! $this->legal->hasAcceptedCurrent($user)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                throw new ApiException(403, 'legal_acceptance_required', 'You must accept the current legal documents before continuing.');
            }

            return redirect()->route('legal.accept');
        }

        return $next($request);
    }

    private function isExempt(Request $request): bool
    {
        if ($request->routeIs(
            'logout',
            'api.v1.me',
            'api.v1.legal.index',
            'api.v1.me.legal-acceptances',
            'legal.show',
            'legal.accept',
            'legal.accept.store',
        )) {
            return true;
        }

        $path = trim($request->path(), '/');

        return $path === 'legal'
            || str_starts_with($path, 'legal/')
            || str_starts_with($path, 'api/v1/me/export')
            || str_starts_with($path, 'api/v1/me/delete');
    }
}
