<?php

namespace App\Http\Controllers;

use App\Models\City;
use Illuminate\Http\Request;

class PageController extends Controller
{
    public function home()
    {
        return view('home');
    }

    /** ?city={id} preselects a city (used by links to a given city). Defaults to Agadir, else the first city. */
    public function climate(Request $request)
    {
        $cities = $this->locations($request);
        $selected = $cities->firstWhere('id', $request->integer('city'))
            ?? $cities->firstWhere('name', 'Agadir')
            ?? $cities->first();

        return view('climate', ['cities' => $cities, 'selected' => $selected?->id]);
    }

    /** The rotation planner (the core of the app). ?city={id} preselects a field location. */
    public function planner(Request $request)
    {
        $cities = $this->locations($request);
        $selected = $cities->firstWhere('id', $request->integer('city'))?->id;

        return view('planner', ['cities' => $cities, 'selected' => $selected]);
    }

    /** Preset cities, plus the farmer's own field when the URL points to one (?city=id). */
    private function locations(Request $request)
    {
        return City::where('is_preset', true)
            ->orWhere('id', $request->integer('city'))
            ->orderBy('is_preset')->orderBy('name')
            ->get();
    }

    public function map()
    {
        return view('map');
    }

    /**
     * Switch language and return to the page the user was on. Uses the Referer, not back(): back() reads the
     * session's previous URL, which can be an /api/* JSON call made by the page's JavaScript.
     */
    public function lang(Request $request, string $locale)
    {
        if (in_array($locale, config('nasa.locales'), true)) {
            session(['locale' => $locale]);
        }

        $back = (string) $request->headers->get('referer');
        $sameSite = $back !== '' && str_starts_with($back, url('/')) && ! str_contains($back, '/api/');

        return $sameSite ? redirect()->to($back) : redirect()->route('home');
    }
}
