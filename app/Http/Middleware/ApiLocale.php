<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stateless language for the /api/v1 routes (no session): `?lang=` first, then the first supported
 * `Accept-Language` tag, else French. Amazigh (`zgh`) has no server-side texts yet, so it is served in French
 * and the response says so (`Content-Language: fr` + `X-Locale-Fallback: zgh->fr`), letting the client show a notice.
 */
class ApiLocale
{
    /** Client languages with no server-side translation yet, and the language served instead. */
    public const FALLBACKS = ['zgh' => 'fr'];

    public function handle(Request $request, Closure $next): Response
    {
        $supported = config('nasa.locales');
        $requested = $this->requested($request, $supported);
        $locale = in_array($requested, $supported, true) ? $requested : (self::FALLBACKS[$requested] ?? 'fr');

        app()->setLocale($locale);

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set('Content-Language', $locale);
        if ($requested !== null && $requested !== $locale) {
            $response->headers->set('X-Locale-Fallback', "{$requested}->{$locale}");
        }

        return $response;
    }

    private function requested(Request $request, array $supported): ?string
    {
        $lang = strtolower((string) $request->query('lang', ''));
        if ($lang !== '') {
            return $lang;
        }

        // Accept-Language: "ar-MA,ar;q=0.9,fr;q=0.8" → first tag whose language is supported (ary is its own tag).
        foreach ($request->getLanguages() as $tag) {
            $tag = strtolower(str_replace('_', '-', $tag));
            foreach ([$tag, explode('-', $tag)[0]] as $candidate) {
                if (in_array($candidate, $supported, true) || isset(self::FALLBACKS[$candidate])) {
                    return $candidate;
                }
            }
        }

        return null;
    }
}
