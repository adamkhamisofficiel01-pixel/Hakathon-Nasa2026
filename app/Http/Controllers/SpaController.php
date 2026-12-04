<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the React interface (single-page app built by `npm run build` in /frontend into public/app.html).
 *
 * Every page route of the React app (/, /planifier, /climat, /explore, /diagnostic, …) returns the same shell;
 * the React router then draws the right page in the browser. The data comes from the JSON API (/api/v1/*).
 */
class SpaController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse|Response
    {
        // An unknown API route or a missing file must stay a real 404 (never the HTML shell).
        if ($request->is('api/*') || preg_match('~\.[A-Za-z0-9]{1,8}$~', $request->path())) {
            abort(404);
        }

        $shell = public_path('app.html');

        if (! is_file($shell)) {
            return response(
                "The React interface is not built yet.\n\nRun, from the project folder:\n  cd frontend\n  npm install\n  npm run build\n\n"
                ."The old Blade interface is still available at /legacy.\n",
                503,
                ['Content-Type' => 'text/plain; charset=UTF-8'],
            );
        }

        return response()->file($shell, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache', // the shell must always be fresh: it points to the hashed assets
        ]);
    }
}
