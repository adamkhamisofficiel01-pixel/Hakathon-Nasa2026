<?php

use App\Http\Controllers\Api\V1\CityController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\SiteScreeningController;
use App\Http\Controllers\ClimateController;
use App\Http\Controllers\FieldController;
use App\Http\Controllers\LandCheckController;
use App\Http\Controllers\PlanController;
use App\Http\Middleware\ApiLocale;
use Illuminate\Support\Facades\Route;

/*
 * Versioned, stateless JSON API for the React frontend (prefix /api from bootstrap/app.php → /api/v1/*).
 * "api" middleware group: no session, no cookies, no CSRF. Language from ?lang= or Accept-Language (ApiLocale).
 * The handlers are the same controllers as the legacy /api/* routes in routes/web.php (kept for the Blade
 * pages), so both APIs return identical results; only the transport (stateless, CORS) differs.
 */
Route::prefix('v1')->name('v1.')->middleware(ApiLocale::class)->group(function () {
    // Named limiters (AppServiceProvider): separate counters for reads and for field creation.
    Route::middleware('throttle:api-read')->group(function () {
        Route::get('/meta', MetaController::class)->name('meta');
        Route::get('/cities', CityController::class)->name('cities');
        Route::get('/location', [FieldController::class, 'location'])->name('location');
        Route::get('/plan', [PlanController::class, 'plan'])->name('plan');
        Route::get('/trend', [ClimateController::class, 'trend'])->name('trend');
        Route::get('/trends/map', [ClimateController::class, 'map'])->name('trends.map');
        // Real estate: preliminary environmental screening of a stored location (no score, no "safe").
        Route::get('/site-screening', SiteScreeningController::class)->name('site-screening');
    });

    // Creates a location row and may download NASA + SoilGrids data (up to ~90 s): 10 per minute per IP.
    Route::post('/field', [FieldController::class, 'field'])->middleware('throttle:field')->name('field');

    // A lat/lon query may create a location and download data like /field, so it gets the same limit.
    Route::get('/land-check', [LandCheckController::class, 'api'])->middleware('throttle:land-check')->name('land-check');
});
