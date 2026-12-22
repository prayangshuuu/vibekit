<?php

namespace App\Http\Middleware;

use App\Services\SudoService;
use App\Support\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireSudo
{
    public function __construct(private readonly SudoService $sudo) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->sudo->isActive($request)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return ApiError::response($request, 403, 'sudo_required', 'Sudo confirmation is required.');
        }

        return redirect()->guest('/sudo');
    }
}
