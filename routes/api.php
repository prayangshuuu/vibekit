<?php

use App\Http\Controllers\Api\V1\BrandingController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PasskeyController as ApiPasskeyController;
use App\Http\Middleware\RejectAmbiguousAuthentication;
use App\Http\Middleware\RequireSudo;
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
            Route::get('/me/passkeys', [ApiPasskeyController::class, 'index'])->name('api.v1.me.passkeys.index');

            Route::middleware(RequireSudo::class)->group(function (): void {
                Route::patch('/me/passkeys/{passkeyId}', [ApiPasskeyController::class, 'update'])->name('api.v1.me.passkeys.update');
                Route::delete('/me/passkeys/{passkeyId}', [ApiPasskeyController::class, 'destroy'])->name('api.v1.me.passkeys.destroy');
            });
        });
    });
