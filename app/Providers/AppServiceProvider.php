<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // /api/v1 rate limits. Named limiters keep separate counters: with anonymous "throttle:120,1" and
        // "throttle:10,1" both routes share one counter per IP, so a farmer's ten page reads would block their
        // first POST /field. Reads: 120/min. Creating a field (NASA + SoilGrids downloads): 10/min.
        RateLimiter::for('api-read', fn (Request $request) => Limit::perMinute(120)->by('read:' . $request->ip()));
        RateLimiter::for('field', fn (Request $request) => Limit::perMinute(10)->by('field:' . $request->ip()));

        // /api/v1/land-check: a lat/lon query may create a location and call NASA / SoilGrids (like POST /field),
        // so it gets the same 10/min; a stored city_id is a cheap database read (120/min, like the other GETs).
        RateLimiter::for('land-check', function (Request $request) {
            return $request->filled('lat')
                ? Limit::perMinute(10)->by('lc-point:' . $request->ip())
                : Limit::perMinute(120)->by('lc-city:' . $request->ip());
        });
    }
}
