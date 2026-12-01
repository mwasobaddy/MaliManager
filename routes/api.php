<?php

use App\Http\Controllers\Api\ListingController;
use App\Http\Controllers\Api\V1\ListingController as V1ListingController;
use App\Models\ApiKey;
use Illuminate\Support\Facades\Route;

// Public listings: no authentication. The scope only ever returns publicly
// listed units, and the resource carries no owner or tenant data. The
// throttle is deliberately tight: partner traffic belongs on v1 keys.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/listings', [ListingController::class, 'index'])
        ->name('api.listings.index');
});

// Versioned partner API. Keys are hashed at rest, scoped per endpoint,
// and quota-counted per day; breaches answer with a billable-upgrade
// hint instead of a bare 429.
Route::prefix('v1')->middleware('throttle:120,1')->group(function () {
    Route::get('/listings', [V1ListingController::class, 'index'])
        ->middleware('auth.api-key:'.ApiKey::SCOPE_LISTINGS_READ)
        ->name('api.v1.listings.index');
});

// Machine-readable contract for the versioned API. Served by the app
// (not the web server) so tests and partners always see the same file.
Route::get('/openapi.yaml', function () {
    return response()->file(resource_path('docs/openapi.yaml'), [
        'Content-Type' => 'text/yaml',
    ]);
})->name('api.openapi');
