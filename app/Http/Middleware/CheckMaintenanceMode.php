<?php

namespace App\Http\Middleware;

use App\Services\RuntimeSettingsService;
use App\Support\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckMaintenanceMode
{
    public function __construct(private readonly RuntimeSettingsService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settings->flag('flag_maintenance_mode')) {
            return $next($request);
        }

        if ($this->isExempt($request)) {
            return $next($request);
        }

        if ($request->is('api/v1/*') || $request->expectsJson()) {
            return ApiError::response(
                $request,
                503,
                'maintenance',
                'The service is temporarily undergoing maintenance.',
                headers: ['Retry-After' => '300'],
            );
        }

        return response('Service temporarily unavailable for maintenance.', 503, [
            'Retry-After' => '300',
        ]);
    }

    private function isExempt(Request $request): bool
    {
        return $request->is('up')
            || $request->is('login')
            || $request->is('logout')
            || $request->is('admin')
            || $request->is('admin/*');
    }
}
