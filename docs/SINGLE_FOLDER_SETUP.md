# Single-folder setup: Laravel + React

Result: **one project folder** where Laravel is the whole backend (API, data sync, database) and React is the web
interface. Laravel serves both, so there is one server, one port and no CORS.

## How it fits together

```
browser ──► php artisan serve (:8000)
              ├─ /                 → public/app.html   (React shell, built from frontend/)
              ├─ /planifier …      → public/app.html   (React router draws the page)
              ├─ /assets/*, /data/* → static files in public/
              ├─ /api/v1/*         → Laravel JSON API (routes/api.php)
              └─ /legacy/*         → previous Blade pages (routes/web.php)
```

* `frontend/` holds the React sources. `npm run build` (in `frontend/` or at the root) writes the compiled interface
  into `public/` (`app.html`, `assets/`, `data/`). Vite never empties `public/`, so `index.php` and `.htaccess` stay.
* `routes/spa.php` (loaded last by `bootstrap/app.php`) returns `public/app.html` for `/` and for every route that
  matches nothing else. Unknown `/api/*` URLs and missing files (`/assets/x.js`) stay real 404s.
* In development, run React with hot reload (`npm --prefix frontend run dev`, port 8080); Vite proxies `/api` to
  Laravel on port 8000, so nothing else is configured.

## Files added or changed

| Added | Purpose |
| --- | --- |
| `app/Http/Controllers/SpaController.php`, `routes/spa.php` | serve the React shell |
| `tests/Feature/SpaTest.php` | shell, 404 rules, no cookie, `/legacy` and API intact |
| `frontend/vite.config.ts`, `frontend/index.html`, `frontend/src/main.tsx` | Vite single-page build into `../public` |
| `package.json` (root), `frontend/.npmrc` | shortcuts; npm with legacy peer deps |

| Changed | Change |
| --- | --- |
| `bootstrap/app.php` | `then:` callback loads `routes/spa.php` |
| `routes/web.php` | Blade pages under `/legacy` (same route names) |
| `tests/Feature/*` | legacy URLs updated (`/planner` → `/legacy/planner` …) |
| `frontend/package.json` | removed TanStack Start, Nitro, Lovable config; new scripts |
| `frontend/src/routes/__root.tsx`, `router.tsx`, `lib/api/config.ts` | no `<html>` shell; router type registration; same-origin API by default |
| `composer.json`, `start-terra-scope.bat`, `.env.example`, `.gitignore`, `config/cors.php`, `README.md`, `CHANGES.md` | single-folder workflow |

| Removed | Why |
| --- | --- |
| `frontend/src/server.ts`, `frontend/src/start.ts` | server-rendering entries (TanStack Start / Cloudflare) |
| `.lovable/`, `.wrangler`, `.output` | Lovable and Cloudflare tooling are no longer used here |

## Production

1. `composer install --no-dev --optimize-autoloader`, `.env` with `APP_ENV=production`, `APP_DEBUG=false`, Supabase `DB_*`.
2. `npm --prefix frontend install && npm run build`.
3. Point the web server's document root to `public/` (standard Laravel rewrite to `index.php`). Optional: long cache
   for `/assets/*` (file names are hashed); never cache `/app.html`.
4. `php artisan migrate --force`, then `php artisan schedule:work` (or a cron entry) for the monthly data refresh.

## Things to know

* The interface is a **single-page app**: no server rendering any more (the previous TanStack Start build rendered the
  first page on the server). All data already came from the API, so behaviour is the same; the first paint now
  happens in the browser.
* The Lovable sync of the old repository does not apply to this merged folder. Edit `frontend/` directly.
* Backend tests ran on PHP 8.6 (the project requires 8.4+); frontend tests and build on Node with Bun's lockfile.
