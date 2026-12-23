<?php

namespace App\Http\Middleware;

use App\Enums\Module;
use App\Support\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closes a route while one of its modules is off: pages are not found, and the API says the feature is disabled.
 */
class EnsureModuleEnabled
{
    public function handle(Request $request, Closure $next, string ...$modules): Response
    {
        foreach ($modules as $module) {
            if (Module::from($module)->isOn()) {
                continue;
            }

            if ($request->is('api/*')) {
                return ApiError::response($request, 403, 'feature_disabled', 'This feature is currently disabled.');
            }

            abort(404);
        }

        return $next($request);
    }
}
