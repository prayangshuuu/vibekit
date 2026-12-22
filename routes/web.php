<?php

use App\Enums\UserRole;
use App\Http\Middleware\EnsureCurrentAuthRevision;
use App\Http\Middleware\EnsureRole;
use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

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
