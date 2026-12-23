<?php

namespace App\Http\Middleware;

use App\Support\PublicDemo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Uploads go to disk before any form is saved, so the read-only database rule does not cover them. */
class BlockDemoAdminUploads
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('*livewire.upload-file') && $request->user() !== null && PublicDemo::isDemoAdmin()) {
            abort(403, 'The demo admin cannot upload files.');
        }

        return $next($request);
    }
}
