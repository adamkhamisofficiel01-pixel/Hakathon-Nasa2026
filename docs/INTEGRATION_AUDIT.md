# TERRA SCOPE — Technical Integration Audit

**Scope:** `terra-scope-backend/` (Laravel) + `project-migration-hub-main/` (React)
**Date:** 2026-11-15 · **Phase:** investigation only. Neither project was modified, nothing was installed, and no tests were run (see §0.3).

---

## 0. Executive summary

The two projects are **two different products under the same brand**:

| | Backend (`terra-scope-backend`) | Frontend (`project-migration-hub-main`) |
|---|---|---|
| What it is | A finished, data-driven **crop-rotation planner** and land screening tool. It uses NASA POWER, SoilGrids, SRTM, FIRMS and MODIS data, has 131 tests, and renders its own Blade UI | A polished **marketing site + exploratory map**: hero video, About page, a region/province map, a static crop catalogue and 15 illustrative "project concepts" |
| Data | Real, sourced, stored in a DB, computed per point (NASA grid cell ≈ 50 km) | Static TypeScript modules + GeoJSON, region-level, with no backend calls at all |
| UI | Blade + vanilla JS + Leaflet/Chart.js from CDN, "Earth & Atlas" palette (sand / terracotta / Majorelle) | TanStack Start (React 19, SSR) + Tailwind 4 + shadcn/Radix + Motion, forest-green/gold oklch palette |
| Languages | fr, ar, ary (server-side, session) | fr, ar, ary, **zgh (Tifinagh)** (client-side, localStorage) |

**Main conclusion:** the React app has a better visual shell and navigation. The Laravel app has all the real logic. The best integration keeps **Laravel as a stateless JSON API** and **React as the only UI**. The Blade pages stay alive in parallel until each one has a React equivalent. The integration is mostly **new React screens (planner, climate, trend map, land check) wired to existing endpoints**, plus a thin **`/api/v1` layer** in Laravel. Very little existing code needs rewriting.

Biggest blockers, in order:
1. **The frontend's logo, hero video and poster are not in the repo.** They are Lovable asset pointers (`/__l5e/assets-v1/...`) that only resolve on Lovable hosting.
2. **The backend API lives in `routes/web.php`**: session locale, CSRF on `POST /api/field`, and Blade-oriented responses. A cross-origin React client needs a stateless API group.
3. **The two crop and region vocabularies don't match.** Crop IDs: `ble-tendre` vs `soft_wheat`. Region names: `L'Oriental` vs `Oriental`. Dakhla has no preset city. The model is region-level in one project and point-level in the other.
4. **The frontend deploys to Cloudflare Workers via Lovable/Nitro.** The backend needs PHP 8.4 hosting with long requests (up to 90 s) and a cron scheduler.

### 0.3 What was and was not verified

- All source, config, routes, migrations, views, JS, CSS, i18n and test files were read or inspected. Large data files (GeoJSON, fixtures) were sampled.
- **No tests were run.** `vendor/` and `node_modules/` are absent, and installing them was out of scope. Composer and Node are not on this machine's PATH. PHP 8.4.27 is present.
- The backend is a git repo (4 commits, clean tree). The frontend folder is **not** a git repo locally (it is a Lovable export).

---

## TASK 1 — Backend analysis (`terra-scope-backend`)

### 1.1 Architecture
- **Laravel 13.17**, PHP ^8.4. Only runtime dependencies are `laravel/framework` and `laravel/tinker`. No Sanctum, no Inertia, no Vite/Node build.
- Classic MVC with a strong **service layer**. Controllers are thin orchestrators, and every algorithm sits in `app/Services` as **pure PHP** (no I/O) where possible. This makes them easy to reuse behind an API.
- "**Database first**" design: pages never wait for external APIs when data is stored. Artisan commands fill the data, and a new point gets one short on-demand download attempt.
- Config-as-knowledge: every agronomic number is in `config/crops.php` and `config/land_check.php`, each with a source or an `'assumption'` tag.
- `bootstrap/app.php`: web routes + console routes + `/up` health check. Exceptions render as JSON for `api/*`. No custom middleware registered globally.

### 1.2 Routes (`routes/web.php`, all inside the `SetLocale` middleware = web/session group)

| Method | URI | Controller | Throttle | Output |
|---|---|---|---|---|
| GET | `/` | PageController@home | – | Blade |
| GET | `/planner` (`?city=`) | PageController@planner | – | Blade |
| GET | `/climate-detective` (`?city=`) | PageController@climate | – | Blade |
| GET | `/map` | PageController@map | – | Blade |
| GET | `/land-check` (`?city_id=&ha=&irrigated=` or `lat/lon`) | LandCheckController@page | – | Blade (report server-rendered) |
| GET | `/lang/{locale}` | PageController@lang | – | Sets session locale, redirects to Referer |
| GET | `/api/trend?city_id=` | ClimateController@trend | 120/min | JSON |
| GET | `/api/trends/map` | ClimateController@map | 120/min | JSON (cached 24 h) |
| GET | `/api/location?city_id=` | FieldController@location | 120/min | JSON |
| GET | `/api/plan?city_id=&texture=&ph=&om=&om_pct=&soil_source=&last=&before=&irrigated=&w_soil=&w_water=&w_stability=` | PlanController@plan | 120/min | JSON |
| GET | `/api/land-check?...` | LandCheckController@api | 120/min | JSON |
| POST | `/api/field` `{lat, lon}` | FieldController@field | 10/min | JSON (CSRF token required, up to 90 s) |
| GET | `/up` | framework | – | health |

Console schedule (`routes/console.php`): `climate:sync` monthly, `withoutOverlapping`.

### 1.3 Controllers
- **PageController**: Blade pages and the language switch (redirects using the Referer).
- **FieldController**: preset city lookup, or a map pin. The pin is checked against the Morocco bounding box, snapped to the NASA POWER grid (0.5° × 0.625°), and stored as a non-preset `cities` row. NASA monthly+daily and SoilGrids data are then fetched if missing. If NASA fails, it falls back to the nearest preset city with a notice.
- **PlanController**: validates inputs, ensures climate data, builds `seasonProfile`, runs `RotationPlanner`, then `PlanPresenter` (localized sentences).
- **ClimateController**: Sen's slope + Mann–Kendall trends for temperature, rain and farm indicators. Also the map of preset-city trends (DB-only, cached).
- **LandCheckController**: aggregates climate, soil, terrain (on-demand Open Topo Data), FIRMS fires, MODIS NDVI and two planner runs (rainfed and irrigated) into `LandCheckService`. Note: the `lat/lon` variant **creates DB rows and calls external APIs from a GET request**.

### 1.4 Services (the reusable core)

| Service | Role | Pure? |
|---|---|---|
| `RotationPlanner` (570 lines) | Builds all 14³ = 2,744 three-season sequences. Applies hard filters (pH, texture, irrigated-only, more than 2 cereals in a row, repeated legume or oilseed, more than one fallow). Scores 4 criteria (soil, water, resilience, stability across dry/normal/hot scenarios), weighted by sliders. Returns the top 3 with distinct first crops, plus drivers, confidence, "why not" and every rejected sequence | ✅ |
| `PlanPresenter` | Planner codes → fr/ar/ary sentences, crop catalogue with family colours, season labels | uses `__()` + locale |
| `NasaPowerService` (417) | NASA POWER client (AG community, no key), DB-first storage, chunked upserts, annual series, `seasonProfile()` (median, bad-year percentile, last-10 vs 1991–2020, trend) | I/O |
| `SeasonIndicators` | Season rain (Sep–May), spring heat days ≥ 32 °C, frost days, dry spell (CDD), GWETROOT, heavy-rain days | ✅ |
| `FarmIndicators` | Yearly hot days ≥ 35 °C, dry days, longest dry spell | ✅ |
| `TrendAnalyzer` | Sen's slope, Mann–Kendall (normal approximation), 1991–2020 anomalies, confidence levels | ✅ |
| `SoilGridsService` + `SoilMath` | ISRIC SoilGrids v2.0 client, d_factor conversion, 0–30 cm depth weighting, USDA texture (12 classes), OM = SOC × 1.724, urban-mask fallback 5–10 km N/E/S/W | I/O + ✅ |
| `FieldLocator` | Grid snap, Morocco bounding box (20.7–36.0 N, −17.2 to −0.9 E), nearest preset, haversine | ✅ |
| `LandCheckService` (786) | FAO 1976 S1/S2/S3/N classes per factor (law of the minimum), drought frequency, FAO-56 irrigation need, K factor (EPIC), erosion indicator, fire and vegetation sections, confidence | ✅ |
| `Evapotranspiration` | FAO-56 Penman–Monteith (monthly), Hargreaves fallback, Kc curve, USDA-SCS effective rain, m³ conversion | ✅ |
| `TerrainService` | Open Topo Data SRTM 30 m, 3×3 grid, Horn slope | I/O + ✅ |
| `FireHistoryService` | FIRMS detections per year within 2 and 10 km (bounding box + distance, no PostGIS) | DB |
| `VegetationService` | ORNL MODIS MOD13Q1 NDVI (10 dates per request, resumable), season analysis | I/O + ✅ |

### 1.5 Models & database
Models: `City`, `ClimateData`, `ClimateIndicator`, `SoilProfile`, `TerrainProfile`, `User` (unused scaffold). There are **no Eloquent models** for `fire_detections` and `ndvi_observations`; they use the query builder.

| Table | Key columns | Notes |
|---|---|---|
| `cities` | name, name_ar, region, latitude, longitude, is_preset, power_elevation | 22 seeded presets + user grid cells (`is_preset=false`) |
| `climate_data` | city_id, parameter, value, unit, recorded_at, source | unique (city, parameter, date), the largest table |
| `climate_indicators` | city_id, year, indicator, value | unique (city, year, indicator) |
| `soil_profiles` | clay, sand, silt, soc, ph, nitrogen, texture_class, sample_lat/lon, source | 1 per city |
| `terrain_profiles` | elevation, slope_pct, sample point | 1 per city |
| `fire_detections` | lat, lon, acq_date/time, instrument, confidence, frp, type | imported CSV, idempotent |
| `ndvi_observations` | city_id, observed_on, ndvi, sample point | via `vegetation:sync` |
| users / cache / jobs / sessions | Laravel defaults | auth unused |

Two historical migrations create and then drop `space_events` and `alerts`; they are harmless. Dev uses SQLite (`database/database.sqlite`, not present locally). Production is planned on **Supabase PostgreSQL** but "only tested on SQLite so far" (CHANGES.md).

### 1.6 External APIs
| Provider | Use | Called from web requests? |
|---|---|---|
| NASA POWER (monthly + daily point API) | climate, soil wetness, ET₀ inputs | on-demand for new points only (20 s timeout) |
| ISRIC SoilGrids v2.0 | topsoil | on-demand for new points |
| Open Topo Data (SRTM 30 m) | elevation, slope | on-demand in land check (15 s), 1 call/s, 1,000/day limit |
| NASA FIRMS | fire history | **never**: offline CSV import |
| ORNL DAAC MODIS | NDVI | **never**: `vegetation:sync` (~20 min/location) |
| CDNs | Leaflet 1.9.4, Chart.js 4.4.3, Google Fonts, OSM tiles | browser |

### 1.7 Agricultural algorithms (summary)
Rotation scoring (4 criteria, 0–100), FAO land suitability classes, FAO-56 Penman–Monteith ET₀ and irrigation need, Sen's slope and Mann–Kendall trends, ETCCDI-style indicators (FD, CDD), EPIC soil erodibility K, Horn slope, NDVI seasonality, and drought frequency (< 75 % of the median). All are deterministic and unit-tested. Every constant is sourced or tagged `'assumption'`; the list of assumptions is in README and CHANGES.md.

### 1.8 Existing UI (Blade)
5 pages (home, planner, climate, map, land-check) + layout + field-picker partial. Vanilla JS in `public/js/` (`planner.js` 405 lines, `climate.js`, `map.js`, `field-picker.js`, `land-check.js`). One stylesheet, `public/css/app.css` (390 lines), with `:root` tokens: `--ink #16213A`, `--sand #F6F1E7`, `--majorelle #2E43B8`, `--terracotta #B4472A`, `--saffron`, `--oasis`, crop-family colours, and diverging data scales. Fonts: Bricolage Grotesque + Cairo. RTL is handled with `dir` on `<html>`.

### 1.9 i18n
`lang/{fr,ar,ary}/ui.php` hold ~463 keys each, plus `validation.php`. Locale comes **from the session only** (`SetLocale`). Many API responses contain **localized sentences built server-side** (planner explanations, trend sentences, labels).

### 1.10 Tests
- 9 unit files (Evapotranspiration, FarmIndicators, LandCheckService, LandCheckWater, RotationPlanner, SeasonIndicators, SoilMath, TerrainErosion, TrendAnalyzer).
- 11 feature files (ClimateSync, FieldApi, FireHistory, LandCheck, MapApi, PlanApi, SeasonProfile, SoilSync, Terrain, TrendApi, Vegetation).
- About **131 test methods**, in-memory SQLite, and recorded real API responses in `tests/Fixtures`, so the suite runs without network (`Http::fake`).
- Not run in this audit (no `vendor/`).

### 1.11 Deployment configuration
- `.env.example`: SQLite dev, a commented Supabase `pgsql` block (`DB_SSLMODE=require`, session pooler for IPv4), `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, `APP_DEBUG=true`, `APP_LOCALE=fr`.
- Needs a **cron** (`schedule:run`) and `max_execution_time ≥ 90`.
- `start-terra-scope.bat` runs `php artisan serve` on 8000 (Windows demo launcher).
- No Dockerfile, CI or reverse-proxy config. No `config/cors.php`, so framework defaults apply. No `routes/api.php`.

---

## TASK 2 — Frontend analysis (`project-migration-hub-main`)

### 2.1 Architecture
- **TanStack Start 1.168** (SSR React framework) + **TanStack Router 1.170** (file-based) + **React Query 5**, **React 19.2**, **Vite 8.1.5** (pinned), **Tailwind CSS 4.2** (CSS-first `@theme`), TypeScript strict (`exactOptionalPropertyTypes`, `noUncheckedIndexedAccess`).
- Build and hosting are tied to **Lovable**: `@lovable.dev/vite-tanstack-config` bundles the plugins and builds with **Nitro, targeting Cloudflare Workers** by default. `AGENTS.md` says not to add plugins manually, not to set `ssr.external`, and not to compress responses.
- `src/server.ts`: an SSR error wrapper. `src/start.ts`: error middleware + TanStack **CSRF middleware for server functions** (no server functions exist yet).
- **No backend calls at all.** The only `fetch` loads `/data/morocco-*.geojson`. No `.env`, no secrets, no auth, no DB (confirmed by `.lovable/migrate-external-project/ledger.json`).
- Package manager: **Bun** (`bun.lock`, `bunfig.toml` with a 24 h release-age guard). The README says npm.

### 2.2 Routes
| File | URL | Content |
|---|---|---|
| `__root.tsx` | shell | `<html>`, head/meta, Google Fonts, I18nProvider, QueryClientProvider, 404 + error components |
| `index.tsx` | `/` | SiteNav, Hero (video), HomeAbout, SiteFooter |
| `explore.tsx` | `/explore` | ExploreView (map + panels) |
| `a-propos.tsx` | `/a-propos` | AboutView |

`routeTree.gen.ts` is generated and must not be edited by hand.

### 2.3 Components
- `components/site/`: `SiteNav` (fixed, animated, scroll scrim, mobile menu, light/dark tone), `Hero` (autoplay video with poster fallback), `HomeAbout`, `SiteFooter` (social placeholders, `contact@terrascope.ma` placeholder), `ExploreLink` (white reveal transition into /explore), `LanguageSwitcher`, `LanguageMark`, `TopoLines` (decorative SVG), `ComingSoon` (**unused**).
- `components/explore/`: `ExploreView` (owns all state), `ExploreMap` (17 KB, plain Leaflet imported dynamically for SSR safety, regions/provinces toggle, crop-presence choropleth, project markers, popups with HTML escaping), `ExplorePanel`, `LocationSummary`, `ProfileSelector` (farmer / entrepreneur), `FarmerExperience` (crop catalogue with search, filter chips and a detail dialog), `EntrepreneurExperience` (15 illustrative projects, filter, locate on map), `controls.tsx`, `icons.ts`.
- `components/about/AboutView.tsx`.
- `components/ui/`: ~45 shadcn/Radix primitives (new-york style). **Only `button` and `dialog` are actually used.**

### 2.4 Design system
- Defined in `src/styles.css` (31 KB), all in **oklch**, registered in `@theme inline`.
- Brand: `--forest oklch(0.22 0.045 160)`, `--ivory`, `--gold oklch(0.78 0.13 82)`, `--paper #fff`. Primary `#4F8A55`-ish, card `#123D2A`, accent `#A7C99A`. The default theme is **dark** (forest background); `/explore` uses white paper.
- Map colour system: `--map-crop-1..5`, boundary, province, selection gold, and category hues, in three palettes (natural, high-contrast, print).
- Hero veil, vignette and fade gradients; glow shadows.
- **Typography:** Manrope (sans), JetBrains Mono (eyebrows/labels), IBM Plex Sans Arabic (ar/ary). The CSS references **Noto Sans Tifinagh, but the Google Fonts link does not load it**, so zgh falls back to system fonts.
- Letter-spacing is disabled for Arabic and Tifinagh (correct).

### 2.5 Navigation
Fixed top nav: Home / Explore / À propos, with the language switcher and a mobile sheet. Footer repeats the links. Explore entry uses the reveal transition. There are no links to planner, climate, map or land-check features (they don't exist here).

### 2.6 Maps
Leaflet 1.9.4 (npm) with OSM raster tiles tinted via CSS. GeoJSON boundaries in `public/data` (country 80 KB, regions 160 KB, provinces 369 KB; geoBoundaries, ODbL). Client-side point-in-polygon (`geo.ts`, `morocco.ts`). Fly-in animation from a world view. Colours come from CSS classes (`ts-boundary`, `ts-marker`, `ts-popup`).

### 2.7 Animations
`motion` 12 (`motion/react`): staggered rise-in, `AnimatePresence` panel transitions, nav entrance, hero eyebrow. `useReducedMotion` is respected throughout. CSS keyframes: `reticle-pulse`, `panel-shimmer`, `shimmer-sweep`, `scroll-dot`, `lang-menu-in/out`. `tw-animate-css` is also present.

### 2.8 Static data (`src/lib/terrascope/`)
- `regions.ts`: the 12 regions, spelled exactly as in the GeoJSON (test-enforced).
- `crops.ts`: about 30+ crops (cereals, vegetables, legumes, fruit, aromatic, fodder) with French slugs (`ble-tendre`, `pommes-de-terre`…) and indicative `knownRegions`.
- `projects.ts`: **15 illustrative concepts** ("Concept illustratif — non existant, non approuvé"), each with lat/lon.
- `mapStats.ts`: crop-count classes per region.
- `advisor/agronomy.ts` + `advisor/climate.ts`: a region-level advisor model (water need, yields, costs, risks). **Not imported anywhere (dead code)**; it corresponds to unfinished roadmap item 9.
- `site.ts`: placeholder contact and social links.

### 2.9 Assets
| Asset | Status |
|---|---|
| `terrascope-logo.png`, `-logo-dark.png`, `-emblem.png`, `-hero-poster.jpg`, `-hero.mp4` (16.7 MB) | **Only `.asset.json` pointers** to `/__l5e/assets-v1/<uuid>/…`, served by Lovable's CDN. **The binaries are not in the folder** |
| `profile-farmer.jpg` (207 KB), `profile-investor.jpg` (147 KB) | Present but **unused** |
| `public/data/*.geojson` | Present (~610 KB total) |
| `favicon.ico`, `robots.txt` | Present |

### 2.10 Languages
`fr` (default, SSR), `ar` (RTL), `ary` Darija (RTL), `zgh` Amazigh in Tifinagh (LTR). Dictionaries: `messages/*.ts` (~390 lines each, typed against `fr`), `content/*.ts` (crop and project texts), `places-ar.ts`, `places-zgh.ts`. The choice is stored in `localStorage["terrascope.lang"]` and applied after hydration (French SSR, so there is a flash of French for other languages). Radix `DirectionProvider` is used. The `export` / `exportPage` message blocks exist, but there is **no `/export` route** (roadmap item 5 is not done).

### 2.11 Dependencies & tests
- Dependencies: Radix (~25 packages), react-hook-form + zod, recharts 2, embla, vaul, sonner, cmdk, date-fns, lucide-react, leaflet. Many are unused (shadcn scaffold).
- Dev: ESLint 9, Prettier, Vitest 4 + jsdom + Testing Library, and **nitro `3.0.260603-beta`**.
- Tests: `app-routing.test.tsx` (route `/` matches) and `terrascope-data.test.ts` (region names vs GeoJSON, crop counts, filters, project markers inside regions).
- `roadmap.md`: 9 items, only #0 is done.

---

## TASK 3 — Compatibility

### 3.1 Reusable directly
- **All backend services and algorithms** (`app/Services/*`), configs (`crops.php`, `land_check.php`), migrations, seeders, Artisan commands, scheduler and tests. These are framework-agnostic and already return arrays.
- **Existing JSON endpoints**: `/api/plan`, `/api/trend`, `/api/trends/map`, `/api/location`, `/api/land-check` already return JSON a React client can consume.
- **Frontend shell**: SiteNav, SiteFooter, Hero, HomeAbout, AboutView, I18nProvider, LanguageSwitcher, design tokens, motion patterns, the Leaflet SSR-safe loading pattern, GeoJSON boundaries, `geo.ts` helpers, shadcn primitives (slider, select, tabs, radio-group, progress, tooltip are already in the repo for the planner form).
- `recharts` (already a dependency) can replace Chart.js for the trend charts.

### 3.2 Needs adaptation
| Item | Why | Adaptation |
|---|---|---|
| API routes | In `web.php`: session, CSRF, session locale | Add `routes/api.php` (`/api/v1`, stateless `api` middleware) that calls the **same controllers/services**. Keep the old routes for Blade |
| Locale for the API | `SetLocale` reads the session only | Add a stateless locale middleware (`?lang=` or `Accept-Language`). Map `zgh` to `fr` (or add zgh later) |
| `POST /api/field` | CSRF token from Blade meta tag | Exempt it in the API group (stateless), with throttling kept or tightened |
| Long requests (20–90 s) | A new point downloads NASA + SoilGrids synchronously | React: explicit loading state, abort controller, retry message. Hosting: proxy timeout ≥ 90 s. Later: queue job + polling |
| Server-built sentences | The API returns fr/ar/ary text | Keep it (it's a strength). The frontend sends `lang`; zgh shows French until translated |
| `ExploreMap` | Region/province selection only | Add a "point" mode (click → `POST /api/v1/fields`) and an optional preset-city layer from `/api/v1/cities` |
| `FarmerExperience` | Static catalogue, unrelated to the planner | Keep as a "crop encyclopaedia" and add a CTA "Plan my rotation" that opens the planner with the region's nearest preset |
| Region names | backend `Oriental` vs GeoJSON `L'Oriental`; Dakhla has no preset | A mapping table in the frontend (or a migration to align `cities.region`) |
| Crop IDs | `ble-tendre` (FE) vs `soft_wheat` (BE); FE ~30+ crops vs BE 14 field crops | A mapping table FE→BE for the 9 overlapping crops; the BE catalogue is the source of truth for the planner |
| Blade palette vs React palette | Two different brand identities | React's forest/gold wins for the shell. Keep the backend's **crop-family colours and diverging data scales** as data tokens (they encode meaning) |
| Language storage | FE localStorage vs BE session | FE is the source of truth and sends it with every request |

### 3.3 Needs replacement
- Blade pages + `public/js/*.js` + `public/css/app.css` → React routes (gradually; delete only after parity and your approval).
- Chart.js (CDN) → Recharts (in-bundle).
- Leaflet from CDN (backend) → the npm Leaflet already in the FE.
- Lovable asset pointers → real files you host (see §3.6).
- Session-based `/lang/{locale}` switch → the client-side switcher.

### 3.4 Missing API connections
| Needed by React | Exists? |
|---|---|
| List of preset cities (+ ar names, region, lat/lon) | ❌ Blade embeds it in HTML. **New `GET /api/v1/cities`** |
| Crop catalogue (names, family, colours, calendar) | ⚠️ Only inside the `/api/plan` response. **New `GET /api/v1/crops`** |
| Soil texture enum, OM classes, slider defaults, Morocco bounds | ❌ Hard-coded in Blade/JS. **New `GET /api/v1/meta`** |
| Field from point | ✅ `POST /api/field` (needs a stateless version) |
| Plan, trend, trend map, land check | ✅ (needs v1 aliases + stateless locale) |
| Region-level aggregates for the Explore choropleth | ❌ Optional. Could aggregate preset-city trends by region |
| Health check | ✅ `/up` |

### 3.5 Framework conflicts
- **Two servers, two runtimes**: PHP 8.4 vs Node/Bun/Workers SSR. They can't be merged into one process without dropping SSR. Keep them separate (recommended) rather than embedding a React build in `laravel/public`.
- **SSR vs browser-only code**: Leaflet must stay dynamically imported. API calls during SSR on Workers would have to reach the Laravel host from the edge. Recommended: fetch planner data **client-side only** (React Query in components), and leave SSR for the static shell.
- **TanStack CSRF middleware** only applies to server functions, so it won't interfere with calls to Laravel.
- **Lovable sync rules**: if the frontend stays connected to Lovable, hand edits must keep the branch working and must not touch generated files. Leaving Lovable means owning the Vite/Nitro config.
- **`exactOptionalPropertyTypes`** makes API types stricter. Generate or write precise TS types for the JSON payloads.
- No route-name collisions: FE `/`, `/explore`, `/a-propos`; BE pages would move to `/planner`, `/climat`, `/carte`, `/diagnostic-terrain` (or kept in English) in React.

### 3.6 Asset migration problems
1. **Logo, dark logo, emblem, hero poster and hero video are missing locally.** Their URLs are relative (`/__l5e/assets-v1/...`) and only work on the Lovable domain. **You need to export the originals from Lovable** (or download them from the published site) and place them under your own static hosting. Without them, nav, footer, hero and About show broken images.
2. The hero video is **16.7 MB**, above the repo rule of 10 MB per file. Host it on a CDN or object storage (or Supabase Storage), and compress or add a WebM version.
3. `profile-farmer.jpg` and `profile-investor.jpg` are unused and could be removed later (not now).
4. The **Noto Sans Tifinagh** font is not loaded; add it to the Google Fonts link.
5. Backend Blade uses Bricolage Grotesque + Cairo; these are dropped in favour of Manrope / IBM Plex Sans Arabic.
6. GeoJSON (ODbL) and OSM tiles need attribution kept (it is present).

### 3.7 Security concerns
| # | Concern | Severity | Recommendation |
|---|---|---|---|
| S1 | `APP_DEBUG=true` in `.env.example` | High if copied to prod | `APP_DEBUG=false`, `APP_ENV=production` in the prod env |
| S2 | CORS not configured; the framework default allows `*` on `api/*` | Medium | Publish `config/cors.php` and allow only the frontend origin(s) |
| S3 | GET `/api/land-check?lat=&lon=` and `POST /api/field` create DB rows and trigger outbound calls | Medium (cost and abuse) | Keep throttles; apply the 10/min limit to land-check-by-point too; the Morocco bbox already caps rows (~800 grid cells max) |
| S4 | Long synchronous requests (90 s) tie up PHP workers, a cheap DoS vector | Medium | Throttle, cap concurrency, later move to a queue + polling |
| S5 | Throttling per IP only (shared NAT in a demo room) | Low | Acceptable for the MVP; add a per-route key later |
| S6 | No auth anywhere; `users` table unused | Info | Fine for public read-only tools. Add Sanctum only if "my saved fields" is wanted |
| S7 | Supabase credentials in `.env` | Medium | Never in the frontend; Laravel is the only DB client; use the session pooler + `sslmode=require` |
| S8 | Frontend popups build HTML strings | Low | Already escaped (`esc()`). Keep escaping when adding API-driven popups |
| S9 | TLS on Windows (`cURL error 60`) | Ops | Fix `cacert.pem` in php.ini; never disable verification (the README already says so) |
| S10 | Placeholder contact email and social links | Content | Replace before launch |

### 3.8 Deployment challenges
- The frontend targets **Cloudflare Workers** (Lovable). The backend needs a **PHP 8.4 host** with `pdo_pgsql`, `intl` and curl, a **cron**, writable `storage/`, and `max_execution_time ≥ 90`. Typical options: Laravel Forge/VPS, Railway, Render, Fly.io, or shared PHP hosting with cron.
- **Cloudflare timeouts:** if the API is proxied through Cloudflare, the 100 s origin limit is fine for 90 s requests, but tight. Call the API directly from the browser (`api.` subdomain).
- **Data seeding:** `climate:sync` (~2 min), `soil:sync` (5–10 min), `terrain:sync`, `fires:import` (manual FIRMS CSV download), `vegetation:sync` (~20 min/location) must run **once in production before launch**.
- **Postgres is untested.** The README claims compatibility, but only SQLite was exercised. Run the test suite against Postgres before switching.
- **Local toolchain:** Composer and Node/Bun are not on this machine's PATH. Both are needed before any implementation phase.
- The frontend is not under git locally. Initialise or clone it from the Lovable-linked GitHub repo before changing anything.

---

## TASK 4 — Integration architecture (proposal)

### 4.1 Recommended shape: **decoupled SPA/SSR frontend + stateless Laravel JSON API (monorepo)**

```
TERRA-SCOPE-INTEGRATION/              (one git repo, or two repos side by side)
├── backend/                          ← terra-scope-backend (unchanged structure)
│   ├── app/Http/Controllers/Api/V1/  ← NEW thin controllers (or reuse existing ones)
│   ├── app/Http/Middleware/ApiLocale.php   ← NEW: ?lang / Accept-Language
│   ├── app/Http/Resources/           ← NEW (optional): CityResource, CropResource
│   ├── routes/api.php                ← NEW: /api/v1/*
│   ├── config/cors.php               ← NEW: frontend origin only
│   ├── routes/web.php                ← kept as-is until Blade is retired
│   └── tests/Feature/Api/V1/         ← NEW contract tests
├── frontend/                         ← project-migration-hub-main
│   ├── src/lib/api/                  ← NEW
│   │   ├── client.ts                 (base URL from VITE_API_URL, lang param, timeout/abort, error mapping)
│   │   ├── types.ts                  (Plan, Trend, TrendMap, LandCheck, City, Crop, Field)
│   │   └── queries.ts                (React Query hooks: useCities, usePlan, useTrend…)
│   ├── src/lib/terrascope/mappings.ts  ← NEW: FE crop slug ↔ BE key, region name aliases
│   ├── src/routes/planner.tsx        ← NEW
│   ├── src/routes/climat.tsx         ← NEW (climate detective)
│   ├── src/routes/carte.tsx          ← NEW (trend map)  — or a layer inside /explore
│   ├── src/routes/diagnostic.tsx     ← NEW (land check)
│   ├── src/components/planner/       ← NEW: FieldStep, SoilStep, HistoryStep, RotationCard, WhyNot, ClimateShift, Sources
│   ├── src/components/climate/       ← NEW: TrendCards, AnomalyStripes, TrendChart (recharts)
│   ├── src/components/landcheck/     ← NEW
│   └── src/components/field/FieldPicker.tsx ← NEW, shared by planner + land check (Leaflet)
└── docs/INTEGRATION_AUDIT.md
```

### 4.2 API communication
- The browser calls `https://api.<domain>/api/v1/...` directly (CORS), with a Vite dev proxy `/api → http://127.0.0.1:8000` so local dev has no CORS.
- **React Query**: `staleTime` long for cities, crops and meta (they rarely change). Plans are keyed by the full query string (which is also the share URL). `POST /fields` is a mutation with a ≥ 90 s timeout and a progress UI ("Downloading 40 years of NASA data…").
- Every request carries `lang` (`fr|ar|ary`; `zgh` → `fr` fallback until translated) and `Accept: application/json`.
- Error contract: keep Laravel's `{message, errors}` (422) and `{message}` (502). Map these to inline form errors and toasts (sonner is already installed).
- Shareable state lives in the **URL search params** of `/planner` (TanStack Router `validateSearch` with zod, already a dependency), mirroring today's Blade `?city=…&plan=1`.

### 4.3 Authentication considerations
- **Phase 1–6: no authentication.** All tools are public, read-mostly, rate-limited, with no personal data stored.
- If "save my fields / my plans" is wanted later, use **Laravel Sanctum**: SPA cookie mode if FE and API share a parent domain, otherwise tokens. Add a `user_id` (nullable) on `cities` (non-preset) or a new `saved_plans` table.
- Don't use Supabase Auth from the frontend while Laravel owns the DB. It would create two sources of truth.

### 4.4 Database strategy
- **Laravel stays the single owner** of the schema (migrations) and the only DB client. The frontend never connects to the database.
- Dev: SQLite. Prod: Supabase Postgres via the session pooler. First prove the test suite passes on Postgres (add a CI job or a local Postgres run).
- Static frontend data (regions GeoJSON, crop encyclopaedia, illustrative projects) stays in the frontend for now. Moving it to the backend is optional later (a `crops_catalog` table plus admin) and is not needed for integration.
- Add an index on `cities.region` if region aggregates are added.

### 4.5 API endpoints (v1)

| Method | Endpoint | Backed by | New? |
|---|---|---|---|
| GET | `/api/v1/meta` | constants: textures, OM classes, Morocco bounds, grid step, slider defaults, supported locales | new (small) |
| GET | `/api/v1/cities` | `City::where('is_preset', true)` → id, name, name_ar, region, lat, lon, has_climate, has_soil | **new** |
| GET | `/api/v1/cities/{id}` | `FieldController@location` | alias |
| POST | `/api/v1/fields` `{lat, lon}` | `FieldController@field` | alias, stateless, 10/min |
| GET | `/api/v1/crops` | `PlanPresenter::cropList()` (make it public or move it to a resource) | **new** |
| GET | `/api/v1/plan?…` | `PlanController@plan` | alias |
| GET | `/api/v1/cities/{id}/trend` | `ClimateController@trend` | alias |
| GET | `/api/v1/trends/map` | `ClimateController@map` | alias |
| GET | `/api/v1/land-check?…` | `LandCheckController@api` | alias (+ 10/min for `lat/lon`) |
| GET | `/up` | framework | exists |

Keep the old `/api/*` web routes untouched while Blade is still in use.

### 4.6 Frontend modules
`lib/api` (client, types, hooks) · `lib/terrascope/mappings` · `components/field` (shared picker) · `components/planner` · `components/climate` · `components/landcheck` · new routes · nav entries ("Planifier", "Climat", "Diagnostic") · i18n additions for UI chrome only (agronomic sentences come from the API) · data-viz tokens (crop families and diverging scales ported from `app.css` into `styles.css` as `--fam-*`, `--div-*`, `--wet-*`).

### 4.7 Backend services
No change to the algorithm services. New pieces are limited to the `ApiLocale` middleware, `routes/api.php`, `config/cors.php`, two small endpoints (cities, crops/meta), and contract tests. Optional later: a queued `PrepareFieldJob` + `GET /api/v1/fields/{id}/status`, to remove the 90 s synchronous request.

---

## TASK 5 — Feature mapping

| # | Feature | Existing project | Current status | Required action |
|---|---|---|---|---|
| 1 | Rotation planner (3 seasons, 2,744 sequences, 4 criteria, top 3) | Backend | ✅ Complete, tested, Blade UI | Build a React `/planner` on `GET /api/v1/plan`; keep the service unchanged |
| 2 | Field picker: preset city | Backend | ✅ `/api/location`, Blade select | `GET /api/v1/cities` (new) + React select |
| 3 | Field picker: map pin / "my location" (grid snap) | Backend | ✅ `POST /api/field` (CSRF, ≤ 90 s) | Stateless v1 route; React `FieldPicker` with long-request UX |
| 4 | Soil prefill (SoilGrids) + editable values + source tags | Backend | ✅ | React SoilStep form (react-hook-form + zod already installed) |
| 5 | Last crops, rainfed/irrigated, 3 priority sliders | Backend | ✅ | React HistoryStep with Radix Slider |
| 6 | Rotation cards (chips by family, score, criteria bars, dry/normal/hot range, explanation, confidence) | Backend | ✅ Blade/JS | React RotationCard; port family colours as tokens |
| 7 | "Why not X?" + all rejected sequences with reasons | Backend | ✅ | React accordion/dialog |
| 8 | "Your field's climate is shifting" block | Backend | ✅ (in plan JSON) | React component |
| 9 | Print / save as PDF + shareable URL | Backend | ✅ | Print CSS in React + URL search params |
| 10 | Climate detective (Sen's slope, Mann–Kendall, anomalies, farm indicators) | Backend | ✅ `/api/trend` + Chart.js | React `/climat` with Recharts |
| 11 | Trend map (22 cities, coloured by trend) | Backend | ✅ `/api/trends/map` + Leaflet CDN | React page or an "Climate trends" layer in `ExploreMap` |
| 12 | Land check before buying (FAO classes, water m³, erosion, fire, NDVI, checklist) | Backend | ✅ Blade + `/api/land-check` | React `/diagnostic` on the JSON API (larger UI; do it last) |
| 13 | FAO-56 ET₀ / irrigation need | Backend | ✅ service | Reuse via land check, no UI work of its own |
| 14 | Terrain / slope (SRTM) | Backend | ✅ on-demand + `terrain:sync` | Reuse |
| 15 | Fire history (FIRMS) | Backend | ✅ needs manual CSV import | Ops task in production |
| 16 | Vegetation history (MODIS NDVI) | Backend | ✅ optional, slow sync | Ops task for demo locations |
| 17 | Data sync commands + monthly scheduler | Backend | ✅ | Production cron |
| 18 | Trilingual server text (fr/ar/ary) | Backend | ✅ session-based | Stateless `?lang=`; zgh fallback, then translate `lang/zgh` later |
| 19 | Language switch `/lang/{locale}` | Backend | ✅ | Replaced by the FE switcher (keep for Blade) |
| 20 | Home page | Both | BE: simple Blade · FE: hero video + about | Use FE; add CTAs to Planner / Climate |
| 21 | Hero video + logos | Frontend | ⚠️ Lovable pointers, binaries missing | Export the originals and host them yourself |
| 22 | About page (`/a-propos`) | Frontend | ✅ | Keep; optionally add the "data sources & limitations" content from the BE README |
| 23 | Explore map (regions/provinces, selection, fly-in) | Frontend | ✅ static | Keep; add point-click → field → planner CTA |
| 24 | Crop-presence choropleth | Frontend | ✅ static, indicative | Keep, labelled "indicative" |
| 25 | Profile selector (farmer / entrepreneur) | Frontend | ✅ | Keep; route "farmer" toward the planner |
| 26 | Farmer crop catalogue (30+ crops, dialog) | Frontend | ✅ static | Keep as an encyclopaedia; link the 9 overlapping crops to BE keys |
| 27 | Entrepreneur: 15 illustrative projects + markers + filters | Frontend | ✅ static, illustrative | Keep the disclaimer; no backend needed |
| 28 | 4-language UI incl. Tifinagh + RTL | Frontend | ✅ (Tifinagh font not loaded) | Load Noto Sans Tifinagh; add planner/climate UI strings in 4 languages |
| 29 | Region-level advisor (`advisor/agronomy.ts`) | Frontend | ❌ Dead code (roadmap #9) | **Decide:** drop it in favour of the BE planner, or keep it for non-field crops later |
| 30 | Export page (PDF/PNG/CSV/GeoJSON) | Frontend | ❌ Strings only, no route (roadmap #5) | Defer; the planner print view covers the farmer need |
| 31 | 404 / error pages, SSR error wrapper | Frontend | ✅ | Keep; add API error states |
| 32 | Footer contact / social | Frontend | ⚠️ Placeholders | Replace with real data |
| 33 | Auth / users | Backend scaffold | ❌ Unused | Not needed now (see §4.3) |
| 34 | Health check | Backend | ✅ `/up` | Use for uptime monitoring |
| 35 | Tests | Both | BE ~131 tests · FE 2 files | Add API contract tests (BE) + API client/mapping/component tests (FE) |

---

## TASK 6 — Implementation roadmap (small, safe phases)

Each phase is independently shippable, can be undone, and leaves both existing apps working. **Nothing starts without your approval.**

### Phase 0 — Environment & safety net
- **Objective:** be able to build and test both projects before changing anything.
- **Files affected:** none in the source. Install Composer + Node/Bun on the machine; `git init` (or clone from GitHub) for the frontend; create a local `.env` from `.env.example`.
- **Expected result:** `php artisan test` is green; `bun run test` / `bun run build` is green; `php artisan serve` + `bun dev` both run.
- **Tests:** full backend suite, frontend vitest, manual smoke of the 5 Blade pages and 3 React pages.
- **Risks:** PHP extensions missing (`intl`, `pdo_sqlite`), cURL CA bundle on Windows, Bun/Vite 8 install issues, the frontend's Lovable plugin needing network.

### Phase 1 — Recover assets
- **Objective:** remove the Lovable-CDN dependency for the logo, emblem, poster and video.
- **Files affected:** `frontend/public/brand/*` (or a CDN), `src/assets/*.asset.json` consumers (`SiteNav`, `SiteFooter`, `Hero`, `AboutView`, `ComingSoon`), `__root.tsx` (add the Noto Sans Tifinagh font).
- **Expected result:** the site renders with all images when served from localhost.
- **Tests:** visual check in 4 languages, Lighthouse for video weight, a test that no `/__l5e/` URL remains.
- **Risks:** the original files may be unavailable outside Lovable; the 16.7 MB video needs separate hosting; Lovable sync may overwrite manual changes if still connected.

### Phase 2 — Stateless API layer (backend, additive only)
- **Objective:** expose `/api/v1/*` for React without touching existing routes.
- **Files affected:** NEW `routes/api.php`, `app/Http/Middleware/ApiLocale.php`, `config/cors.php`; EDIT `bootstrap/app.php` (register `api:` routes); NEW small `MetaController` / `CityController` / `CropController` (or methods); possibly make `PlanPresenter::cropList()` public.
- **Expected result:** all endpoints in §4.5 answer JSON with `?lang=`, no session and no CSRF; CORS only for the configured origin; old `/api/*` and Blade unchanged.
- **Tests:** new `tests/Feature/Api/V1/*` (status codes, JSON shape, locale switching, CORS headers, throttling, 422/502 paths); the existing 131 tests stay green.
- **Risks:** route-name collisions (`api.*` names already used in web.php; prefix v1 names); `exists:cities,id` + locale differences; CORS misconfiguration.

### Phase 3 — Frontend API foundation
- **Objective:** a typed client and hooks, with no UI change yet.
- **Files affected:** NEW `src/lib/api/{client,types,queries}.ts`, `src/lib/terrascope/mappings.ts`, `.env.example` (`VITE_API_URL`), `vite.config.ts` (dev proxy via `defineConfig({ vite: { server: { proxy } } })`, per the AGENTS rules).
- **Expected result:** `useCities()` etc. work in dev against the local Laravel.
- **Tests:** vitest with mocked fetch (URL building, lang param, error mapping, timeout); a mapping test (every FE region alias resolves; every mapped crop key exists in `/api/v1/crops` fixture).
- **Risks:** SSR running hooks on the server (use client-only queries / `enabled` guards); the strict TS options; the base URL differing per environment.

### Phase 4 — Planner page (core value)
- **Objective:** React `/planner` with parity to the Blade planner.
- **Files affected:** NEW `src/routes/planner.tsx`, `src/components/field/FieldPicker.tsx`, `src/components/planner/*`, i18n messages (4 languages, UI chrome only), `styles.css` (crop-family tokens), `SiteNav` (new nav item).
- **Expected result:** pick a city or pin → soil prefill → history and sliders → 3 rotations, why-not, climate block, print view, shareable URL; works in RTL.
- **Tests:** component tests (form validation, URL ↔ state round trip, rendering a recorded `/api/plan` fixture); manual comparison with Blade results for 3 cities; RTL check.
- **Risks:** the 20–90 s first-pin request (UX, timeouts); Leaflet SSR; zgh has no server sentences (fallback to French, so mixed-language screens); scope creep on design.

### Phase 5 — Climate detective + trend map
- **Objective:** React `/climat` and the trend map (a separate page or an Explore layer).
- **Files affected:** NEW `src/routes/climat.tsx`, `src/components/climate/*` (Recharts), `ExploreMap.tsx` (optional trend layer: additive props), data-scale tokens.
- **Expected result:** same numbers as the Blade pages; diverging colour scales preserved.
- **Tests:** chart data transform tests from a recorded `/api/trend` fixture; a visual check.
- **Risks:** adding a layer to the 17 KB `ExploreMap` may break the existing state sync (a separate component is safer); colour accessibility.

### Phase 6 — Explore ↔ Planner bridges
- **Objective:** connect the marketing experience to the real tools.
- **Files affected:** `FarmerExperience.tsx`, `ProfileSelector.tsx`, `LocationSummary.tsx`, `Hero.tsx`/`HomeAbout.tsx` (CTAs), `mappings.ts`.
- **Expected result:** "Plan my rotation here" from a region (nearest preset) or a clicked point; crop dialog links to the planner for the overlapping crops.
- **Tests:** existing `terrascope-data.test.ts` stays green; new mapping tests; manual flow test.
- **Risks:** region ≠ climate cell (a region spans several zones); this must be shown honestly in the UI.

### Phase 7 — Land check page
- **Objective:** React `/diagnostic` on `/api/v1/land-check`.
- **Files affected:** NEW `src/routes/diagnostic.tsx`, `src/components/landcheck/*`, i18n.
- **Expected result:** parity with the Blade report, including "not assessed" sections, the checklist and warnings.
- **Tests:** render tests for each section with fixtures (full data, missing terrain, empty fires, no NDVI).
- **Risks:** the largest payload and UI; the on-demand terrain call adds latency; the legal/ethical wording ("never says buy") must be preserved exactly.

### Phase 8 — Production deployment
- **Objective:** both apps online, talking to each other.
- **Files affected:** backend prod `.env` (pgsql, `APP_DEBUG=false`, CORS origin), cron entry, frontend env `VITE_API_URL`, hosting configs (possibly a Dockerfile, CI workflow).
- **Expected result:** `api.<domain>` (Laravel + Supabase) and `<domain>` (frontend), seeded data, monthly sync running.
- **Tests:** backend suite **on Postgres**; smoke test of every v1 endpoint in prod; one end-to-end new-pin flow; uptime on `/up`.
- **Risks:** Postgres incompatibilities (untested); host execution-time limits; NASA/SoilGrids rate limits during the initial sync; FIRMS manual import forgotten.

### Phase 9 — Retire Blade (optional, last)
- **Objective:** a single UI.
- **Files affected:** `resources/views/*`, `public/js/*`, `public/css/app.css`, the web routes for pages (could redirect to the React URLs).
- **Expected result:** Laravel is API-only; old URLs redirect (share links keep working).
- **Tests:** redirect tests for `/planner?…`, `/climate-detective?city=`, `/map`, `/land-check?…`; full suite.
- **Risks:** breaking existing shared links (WhatsApp); losing the no-JS print fallback. Do this only after parity is confirmed.

### Later / optional
Queue-based field preparation (removes the 90 s requests), Tifinagh server translations (`lang/zgh`), Sanctum saved plans, the export page (roadmap #5), deciding the fate of `advisor/agronomy.ts`, and pruning unused shadcn components and dependencies.

---

## Decisions needed from you before Phase 0

1. **Keep Lovable** connected for the frontend (and accept its constraints), or take it fully local?
2. **Monorepo** (`backend/` + `frontend/`) or two repositories?
3. Can you **export the original logo, emblem, poster and video** from Lovable?
4. Target **hosting** for Laravel (needs PHP 8.4 + cron + 90 s requests) and for the frontend (Cloudflare Workers via Lovable, or another host)?
5. **Amazigh (zgh)** for the planner: French fallback for server sentences for now, or translate `lang/zgh` as part of the work?
6. **Region-level advisor** (`advisor/agronomy.ts`): drop it, or keep it for crops outside the planner's 14?
7. Final URL language for the new pages (`/planner` vs `/planifier`, `/climat`, `/diagnostic`…)?
