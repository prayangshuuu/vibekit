<?php

use App\Http\Middleware\EnsureCurrentAuthRevision;
use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth', 'verified', EnsureCurrentAuthRevision::class])->group(function (): void {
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
