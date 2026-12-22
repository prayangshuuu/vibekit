<?php

use App\Http\Controllers\Api\V1\BrandingController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Middleware\RejectAmbiguousAuthentication;
use App\Http\Middleware\ValidateJsonBody;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->middleware([
        ValidateJsonBody::class,
        RejectAmbiguousAuthentication::class,
        'throttle:api',
    ])
    ->group(function (): void {
        Route::get('/branding', [BrandingController::class, 'show'])->name('api.v1.branding');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('/me', [MeController::class, 'show'])->name('api.v1.me');
        });
    });
