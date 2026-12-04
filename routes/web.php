<?php

use App\Http\Controllers\ClimateController;
use App\Http\Controllers\FieldController;
use App\Http\Controllers\LandCheckController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PlanController;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

// The React interface owns "/" (routes/spa.php). The previous server-rendered Blade pages now live under /legacy
// (same route names, so their links and the legacy tests keep working).
Route::middleware(SetLocale::class)->group(function () {
    Route::prefix('legacy')->group(function () {
        Route::get('/', [PageController::class, 'home'])->name('home');
        Route::get('/planner', [PageController::class, 'planner'])->name('planner');
        Route::get('/climate-detective', [PageController::class, 'climate'])->name('climate');
        Route::get('/map', [PageController::class, 'map'])->name('map');
        Route::get('/land-check', [LandCheckController::class, 'page'])->name('land-check'); // secondary tool
    });

    Route::get('/lang/{locale}', [PageController::class, 'lang'])->name('lang');

    // 120 requests/minute per IP: enough for a demo room sharing one network IP
    Route::middleware('throttle:120,1')->group(function () {
        Route::get('/api/trend', [ClimateController::class, 'trend'])->name('api.trend');
        Route::get('/api/trends/map', [ClimateController::class, 'map'])->name('api.trends.map');
        Route::get('/api/location', [FieldController::class, 'location'])->name('api.location');
        Route::get('/api/plan', [PlanController::class, 'plan'])->name('api.plan');
        Route::get('/api/land-check', [LandCheckController::class, 'api'])->name('api.land-check');
    });

    // A new field may trigger up to three downloads (NASA monthly + daily, SoilGrids): 10 per minute per IP.
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/api/field', [FieldController::class, 'field'])->name('api.field');
    });
});
