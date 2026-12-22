<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateJsonBody
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/v1/*') && $request->isJson()) {
            $raw = $request->getContent();
            if ($raw !== '' && ! json_validate($raw)) {
                throw ApiException::invalidJson();
            }
        }

        return $next($request);
    }
}
