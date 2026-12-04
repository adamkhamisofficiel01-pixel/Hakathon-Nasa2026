<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $locale = session('locale', 'fr');
        if (! in_array($locale, config('nasa.locales'), true)) {
            $locale = 'fr';
        }
        app()->setLocale($locale);

        return $next($request);
    }
}
