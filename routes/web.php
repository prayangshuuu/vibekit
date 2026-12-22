<?php

use App\Enums\UserRole;
use App\Http\Controllers\Auth\EmailOtpController;
use App\Http\Controllers\DemoInboxController;
use App\Http\Middleware\EnsureCurrentAuthRevision;
use App\Http\Middleware\EnsureRole;
use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login/otp', [EmailOtpController::class, 'show'])->name('login.otp');
    Route::post('/login/otp', [EmailOtpController::class, 'issue'])->name('login.otp.issue');
    Route::post('/login/otp/verify', [EmailOtpController::class, 'verify'])->name('login.otp.verify');
});

Route::get('/demo/inbox', [DemoInboxController::class, 'index'])->name('demo.inbox');

Route::middleware([
    'auth',
    'verified',
    EnsureCurrentAuthRevision::class,
    EnsureRole::class.':'.UserRole::User->value,
])->group(function (): void {
    Route::get('/dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');
});

Scramble::registerUiRoute('docs/api')
    ->middleware(['web', RestrictedDocsAccess::class])
    ->name('api.docs.ui');

Scramble::registerJsonSpecificationRoute('docs/api/v1.json')
    ->middleware(['web', RestrictedDocsAccess::class])
    ->name('api.docs.json');
