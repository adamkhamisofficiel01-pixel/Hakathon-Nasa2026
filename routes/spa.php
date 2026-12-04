<?php

use App\Http\Controllers\SpaController;
use Illuminate\Support\Facades\Route;

/*
 * The React interface (frontend/ → public/app.html). Registered AFTER web.php and api.php (see bootstrap/app.php),
 * without the "web" middleware group: the shell needs no session, cookie or CSRF token.
 *
 *   /            → React home
 *   /planifier, /climat, /explore, /diagnostic, /diagnostic-immobilier, /a-propos, … → same shell (client-side routing)
 *   /legacy/*    → the previous server-rendered Blade interface (routes/web.php)
 *   /api/v1/*    → the JSON API used by React (routes/api.php)
 */
Route::get('/', SpaController::class)->name('spa');
Route::fallback(SpaController::class);
