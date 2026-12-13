<?php

use App\Http\Controllers\Api\CollectController;
use App\Http\Controllers\Api\ServerErrorController;
use Illuminate\Support\Facades\Route;

// Public, unauthenticated, CORS-open ingestion endpoints hit by the
// tracking snippet embedded on customer sites. No auth is possible here —
// hits are routed by the page's Origin host (see CollectController) and
// rate limited.
Route::middleware('throttle:analytics-ingest')->group(function () {
    Route::post('/collect', [CollectController::class, 'store']);
    Route::post('/collect/duration', [CollectController::class, 'duration']);
    Route::post('/collect/event', [CollectController::class, 'event']);
    Route::post('/collect/error', [CollectController::class, 'error']);
    Route::post('/collect/vitals', [CollectController::class, 'vitals']);
});

// Server-side exceptions from a monitored site's backend. Routed by domain
// like the tracker, or by server key for sites that require one.
Route::post('/collect/server-error', [ServerErrorController::class, 'store'])->middleware('throttle:server-errors');
