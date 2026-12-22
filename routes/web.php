<?php

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Scramble::registerUiRoute('docs/api')
    ->middleware(['web', RestrictedDocsAccess::class])
    ->name('api.docs.ui');

Scramble::registerJsonSpecificationRoute('docs/api/v1.json')
    ->middleware(['web', RestrictedDocsAccess::class])
    ->name('api.docs.json');
