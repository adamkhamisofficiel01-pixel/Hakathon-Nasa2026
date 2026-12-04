# What changed

TERRA SCOPE is now an entry for the NASA Space Apps Challenge 2026 challenge
**"Field Shift: Adapting Farms with NASA Data"**. The first section below describes that switch (November 2026).
The older sections describe the earlier work, from "NASA Morocco" to TERRA SCOPE, done for the challenge
"Be An Earth System Trend Detective!".

---

# Single folder: Laravel backend + React interface (November 2026)

- **Why:** backend and frontend were two separate projects (`terra-scope-backend`, `project-migration-hub-main`) run on
  two ports with CORS. They are now **one folder**, served by one `php artisan serve`.
- **Frontend:** moved to `frontend/`; converted from TanStack Start (server rendering for Cloudflare) to a plain
  **Vite single-page app** with TanStack Router. Removed: `@tanstack/react-start`, `nitro`, `@lovable.dev/vite-tanstack-config`,
  `src/server.ts`, `src/start.ts`. Added: `vite.config.ts` (builds into `../public`), `index.html`, `src/main.tsx`.
  `src/routes/__root.tsx` lost its `<html>` shell; `I18nProvider` moved to `main.tsx`. The API client defaults to the
  **same origin** (`/api/v1`). Page routes and components are unchanged. 90/90 frontend tests, type check clean.
- **Backend:** new `SpaController` + `routes/spa.php` (registered last in `bootstrap/app.php`, without session or
  cookies): `/` and every unknown page route return `public/app.html`; unknown `/api/*` routes and missing files stay
  real 404s. The Blade pages moved under **`/legacy`** (same route names). Legacy tests updated to the new URLs; new
  `SpaTest`. **153/153 backend tests** pass. API, services, database and migrations are untouched.
- **Tooling:** root `package.json` shortcuts, `composer setup` also builds the interface, `start-terra-scope.bat`
  builds it when missing, CORS now only matters for a separately hosted interface.
- **Moved:** the integration documents to `docs/`, the presentation and pitch material to `extras/`.

---

# Land check before buying — phase 6: vegetation history (November 2026, optional)

- **New:** `ndvi_observations` table, `VegetationService` (ORNL DAAC MODIS/VIIRS Land Product Subsets API, MOD13Q1
  `250m_16_days_NDVI`, at most 10 dates per request as documented; fill values dropped; resumable; pure season analysis),
  `php artisan vegetation:sync {--city=} {--seasons=} {--pause=}`, and a block at the top of “Agricultural potential”:
  inline SVG curve (median of the seasons + latest season, no new JavaScript), the pattern sentence and the hint label.
- **Never in a web request:** the API took ~1 minute per request and returned 503 several times on 2026-11-14. The
  report reads the database only; without NDVI the block says “not assessed”. It is optional: it never lowers the
  confidence badge.
- **Touched:** `LandCheckController`, `LandCheckService` (`vegetationSection()`), `config/land_check.php`, the view,
  `app.css` (chart classes, existing tokens), `lang/*/ui.php`.

### New `assumption` values

| Value | Setting | Why |
|---|---|---|
| `vegetation.seasons` | 10 | limited by the API speed |
| `vegetation.min_valid` | 18 of 23 composites | else the season is skipped |
| `vegetation.peak_min` | NDVI 0.35 (Nov–May) | clearly vegetated season |
| `vegetation.amplitude_min` | 0.15 | peak minus the Jun–Aug minimum |
| `vegetation.evergreen_min` | 0.4 (Jun–Aug minimum) | green all year: trees, orchards, irrigation |
| `vegetation.share_levels` | ≥ 70 % most, ≥ 30 % some, else rare | share of seasons with a clear peak |

---

# Land check before buying — phase 5: fire history (November 2026)

- **New:** `fire_detections` table (lat/lon index, unique key for idempotent imports), `php artisan fires:import {path?}`
  (FIRMS Archive Download CSV, VIIRS and MODIS; keeps archive `type` 0, drops VIIRS low confidence and MODIS < 30 %, drops
  points outside the Morocco box), `FireHistoryService` (counts per year within 2 and 10 km; only years covered by an
  imported instrument count), report row and per-year line labelled *thermal anomalies, agricultural burning included,
  not a wildfire risk model*. Counted at the same farmland point as soil and slope.
- **Data:** no FIRMS file is imported in this copy (the archive must be requested by a teammate), so the live report
  shows fire history as “not assessed” until `fires:import` is run. The test fixtures were loaded once to look at the
  page and then deleted.
- **Touched:** `LandCheckController` (fire lookup, shared sample point), `LandCheckService`, `config/land_check.php`, the
  view, `lang/*/ui.php`.

### New `assumption` values

| Value | Setting | Why |
|---|---|---|
| `fire.levels` | 0 % low, ≤ 25 % moderate, else high | share of covered years with a detection within 2 km |

---

# Land check before buying — phase 4: terrain and erosion (November 2026)

- **New:** `TerrainService` (Open Topo Data `srtm30m`, one call per location with a 3×3 grid 30 m apart, Horn slope,
  ≤ 15 s on demand, no retry), `terrain_profiles` table, `TerrainProfile` model, `php artisan terrain:sync` (preset
  cities; 2 s pause; measured at the SoilGrids sample point). All 23 locations synced on 2026-11-14.
- **Report:** relief block (elevation, slope, S1–N class), soil erodibility K (Williams 1995) in the soil table, slope
  as a factor of every crop's class, *erosion potential on bare soil* (low / moderate / high indicator) in the risks.
  Open Topo Data down or over its limit → “not assessed”, the report still renders.
- **Note for the demo:** the slope of a preset city is measured at its soil sample point, close to the city; SRTM
  includes buildings and trees, so slope can set the class there (Meknès: 10.9 % → S3). A map pin on real farmland is
  the meaningful case.
- **Touched:** `LandCheckController` (terrain lookup), `LandCheckService`, `config/land_check.php`, the view, `lang/*/ui.php`.
- **K factor test:** no published worked example was found; the test checks a case worked by hand from the equation
  (sand 40 %, silt 40 %, clay 20 %, OC 1 % → K = 0.0389). A teammate with access to Williams (1995) should add one.

### New `assumption` values

| Value | Setting | Why |
|---|---|---|
| `factors.slope.s1 / s2 / s3` | 5 / 10 / 20 % | mechanised annual field crops |
| `erosion.k_classes` | < 0.02 low, 0.02–0.04 moderate, > 0.04 high | t·ha·h/(ha·MJ·mm) |
| `erosion.k_points`, `slope_points`, `rain_points` | 0–2, 0–3 (≤ 2 / 5 / 10 %), 0–2 | indicator points |
| `erosion.levels` | ≤ 2 low, ≤ 4 moderate, else high | total points |

---

# Land check before buying — phase 3: water (November 2026)

- **NASA POWER, same client, longer lists.** Monthly: + `RH2M`, `WS2M`, `ALLSKY_SFC_SW_DWN` (checked live for Meknès on
  2026-11-14). The monthly `T2M_MAX` of the API is the month's hottest day, so the daily download now also stores
  monthly **means** of daily Tmax/Tmin (`T2M_MAX_AVG`, `T2M_MIN_AVG`) and yearly **heavy-rain days** (≥ 30 mm). The
  POWER cell elevation (response geometry) goes to the new `cities.power_elevation` column (new migration). All 23
  locations were re-synced with `climate:sync`.
- **New:** `App\Services\Evapotranspiration` (pure FAO-56 functions: Penman–Monteith, Hargreaves, Ra, Kc curve,
  USDA-SCS effective rain, irrigation need, m³), checked against FAO-56 Example 17 (ET₀ 5.72 mm/day).
- **Kc** (FAO-56 Table 12) added to every crop of `config/crops.php`; the planner does not read it.
- **Report:** irrigation need per crop (median and dry year, mm and m³ for the area), ET₀ method line, the
  irrigated class now uses this FAO-56 need, a *heavy rainfall exposure* row in the risks (flood stays “not assessed”),
  and a confidence reason when Hargreaves replaces Penman–Monteith for more than 10 % of months.
- **Touched:** `NasaPowerService` (parameter lists, daily means, elevation, `waterInputs()`), `SeasonIndicators`
  (`heavyRainDays()`, `monthlyMeans()`), `City` (cast), `config/crops.php` (Kc), `ClimateSyncCommandTest` (row counts
  now include the daily means and heavy-rain days).

### New `assumption` values

| Value | Setting | Why |
|---|---|---|
| `water.kc_stages` | 15 / 25 / 40 / 20 % of the season | generic FAO-56 Kc curve shares for all crops |
| `water.dry_percentile` | 80th percentile of the need | dry year = need exceeded 1 season in 5 |
| `heavy_rain.mm` | 30 mm/day | brief threshold (ETCCDI R20mm uses 20 mm) |
| `heavy_rain.levels` | ≤ 1 low, ≤ 3 moderate days/year | exposure level |
| `confidence.et0_fallback_pct` | 10 % of months | Hargreaves share above which confidence drops |
| `factors.irrigation.s1 / s2 / s3` | now 300 / 600 / 900 mm | full FAO-56 need, not a supplement (was 150 / 300 / 500) |
| `crops.vetch_oat.kc` | 0.4 / 1.15 / 0.9 | no vetch row in FAO-56 Table 12 |

---

# Land check before buying — phase 2 (November 2026)

A small, optional tool next to the planner: a one-page agricultural screening of a place (`/land-check`,
`/api/land-check`). It only **aggregates** what the app already has — the season profile, the annual temperature trend,
the stored SoilGrids soil and two runs of the unchanged rotation planner (rainfed and irrigated, neutral priorities, no
previous crop). The planner’s scoring, outputs and routes are unchanged.

- **New:** `LandCheckService` (pure, FAO 1976 S1/S2/S3/N classes, worst-factor rule, drought frequency, confidence
  badge), `LandCheckController`, `config/land_check.php`, `land-check.blade.php`, `public/js/land-check.js`,
  `public/js/field-picker.js` + `partials/field-picker.blade.php` (the planner’s map picker, moved so both pages share
  it), 155 strings × 3 languages, 15 tests.
- **Touched:** `routes/web.php` (2 routes), `planner.blade.php` + `planner.js` (use the shared picker; one link line
  under the results), `home.blade.php` (small outline card below the two doors), `layouts/app.blade.php` (footer link),
  `app.css` (land-check classes, existing tokens only), `lang/*/ui.php`, `lang/*/validation.php`
  (`required_with(out)`, `ha`).
- **Not yet assessed** (shown as such in the report): terrain and erosion, fire history, irrigation need from ET₀.

### `assumption` values to verify (config/land_check.php)

| Value | Setting | Why |
|---|---|---|
| `factors.ph.s2_margin` | 0.3 pH | the edge of an Ecocrop range is treated as less than optimal (S2) |
| `factors.organic_carbon.classes` | high S1, medium S2, low S3 | OM classes of `config/crops.php`; never N on its own |
| `factors.rain.s1 / s2 / s3` | 80 / 60 / 40 % of seasons | share of past seasons meeting the crop’s rainfed minimum (planner water share) |
| `factors.irrigation.s1 / s2 / s3` | 300 / 600 / 900 mm per season (phase 3) | full irrigation need in a median year |
| `factors.drought.ratio` | 0.75 × 1991–2020 median | definition of a drought season |
| `factors.drought.s1 / s2 / s3` | 15 / 30 / 50 % of seasons | worse of 1991–2020 and the last 10 seasons |
| `factors.spring_heat.sensitive` | S1 ≤ 10, S2 ≤ 20 days, else S3 | heat-sensitive crops; worse of median and last-10 mean |
| `factors.spring_heat.tolerant` | S1 ≤ 20, S2 ≤ 35 days, else S3 | |
| `factors.frost.sensitive` | S1 ≤ 2, S2 ≤ 10 days, else S3 | |
| `factors.frost.tolerant` | S1 ≤ 15 days, else S2 | |
| `confidence.high_max / medium_max` | ≤ 1 reason high, ≤ 3 medium, else low | |
| `confidence.far_km` | 30 km | distance from the nearest preset city |
| `confidence.few_seasons` | 30 seasons | |

---

# Switch to Field Shift (November 2026)

The trend analysis stays, but it is now **the evidence behind the rotation advice**. The main product is the
**rotation planner**: "On my field, with my soil and the climate that is shifting, which crop rotation should I
consider for the next 3 seasons, and why?"

### At a glance

| | Before (Trend Detective) | Now (Field Shift) |
|---|---|---|
| **Core** | Climate trends per city | **Rotation planner** for the next 3 seasons |
| **NASA data** | T2M, PRECTOTCORR (monthly), T2M_MAX (daily) | + **GWETROOT, GWETTOP** (monthly), **T2M_MIN** (daily), **growing-season indicators** |
| **Soil** | — | **ISRIC SoilGrids** (texture, pH, organic carbon, nitrogen), editable by the farmer |
| **Location** | 22 preset cities | 22 cities **or any field** tapped on the map (snapped to the NASA POWER grid) |
| **Pages** | Home, Climate Detective, Map | Home, **Planner**, My zone's climate, Map |
| **If NASA is slow** | Re-fetched during the page when data was > 30 days old | **Stored data always served**; only the monthly scheduled sync refreshes it |
| **Tests** | 33 | **85** |

## Phase 0: review fixes

- `composer.json` (and the lock's platform) now require PHP `^8.4`, as the locked packages do.
- **Pages never wait on NASA when data is stored**, however old. A location with no data gets a single attempt with
  a 20 s timeout and no retries. `Schedule::command('climate:sync')->monthly()` in `routes/console.php`.
- **Arabic city names**: new `name_ar` column (new migration), 22 names in `CitySeeder`, used in `ar` / `ary`
  everywhere, including inside generated sentences and the map.
- French numbers in the comparison sentences used the locale-aware formatter; "(monthly)" / "(daily)" in the source
  line are translated.
- **Bug found while testing**: switching language sometimes redirected to a JSON API URL, because `back()` used the
  last API call. It now uses the Referer and falls back to the home page.

## Phase 1: reframed around the farmer's decision

- New navigation: **Planner** · **My zone's climate** (the trend page, renamed, with "This is the evidence the
  planner uses") · **Map** (each city popup has "Plan a rotation here").
- New home page: "Plan your crop rotation for a changing climate", with doors to the planner and to the climate page.
- **Removed the two-period comparison**: `/api/climate`, its controller and service methods, JS, view, CSS,
  24 translation keys and its tests.
- Footer, titles, tagline ("Des rotations de cultures pour un climat qui change"), README and this file now name
  Field Shift.

## Phase 2: more NASA data per location

- Monthly `GWETROOT` and `GWETTOP` (checked live: served by the AG community for Morocco); daily `T2M_MIN`.
- New `SeasonIndicators` (pure PHP), per harvest year: `season_rain` (Sep–May), `spring_heat_days`
  (T2M_MAX ≥ 32 °C in Mar–May), `frost_days` (T2M_MIN ≤ 0 °C in Dec–Feb), `season_dry_spell` (< 1 mm, Nov–Mar),
  `season_gwetroot` (Nov–Apr). Thresholds with sources in `config/crops.php`.
- `NasaPowerService::seasonProfile()`: median, bad-year value (P20 / P80), last-10-season mean vs 1991–2020, Sen's slope
  and Mann–Kendall per indicator.
- Fixtures re-saved from the live API with the new parameters (T2M and PRECTOTCORR values unchanged).

## Phase 3: local soil

- `soil_profiles` table, `SoilGridsService`, pure `SoilMath` (unit conversion with each layer's `d_factor`, 0–30 cm
  depth weighting, USDA texture class, organic-matter class).
- `php artisan soil:sync` (retries, pause between calls, `--force`). **City centres are masked by SoilGrids**, so it
  samples farmland 5 then 10 km away and records the sample point. All 22 cities now have a profile.
- In the planner the soil is pre-filled and editable, with its source ("SoilGrids 250 m" or "you") and the CC-BY credit.

## Phase 4: any field

- `POST /api/field`: the point must be inside the Morocco box, is snapped to the POWER grid cell (0.5° × 0.625°) and
  stored as a `cities` row with `is_preset = false` (new migration); the same cell reuses the row. NASA (monthly + daily)
  and SoilGrids (at the clicked point) are fetched once. Throttled to 10 per minute per IP. If NASA fails, the nearest
  preset city is used with a notice.
- The trend map and the city lists show preset cities only.

## Phase 5: the rotation planner

- `config/crops.php`: 11 rainfed options (durum and soft wheat, barley, oats, chickpea, lentil, faba bean, field pea,
  vetch–oat, rapeseed, fallow) and 3 irrigated-only crops (sugar beet, maize, alfalfa), with **a source for every
  number** (FAO Ecocrop data sheets, FAO Training Manual 3, peer-reviewed papers) or the `'assumption'` tag.
- `RotationPlanner` (pure PHP): 2,744 sequences, hard filters with reasons, four criteria (soil health, water, climate
  shift, stability in dry / normal / hot years), slider weights, top 3 with different first crops, plain-language
  drivers, confidence levels.
- `PlanPresenter` turns the result into fr / ar / ary sentences; `GET /api/plan` validates with translated messages and
  answers a translated 502 when data is missing.
- Planner page: 3 steps (field → soil → last crops and priorities), results with crop chips, criterion bars,
  scenario range, explanations, confidence, "Why not X?", every rejected sequence, "Your field's climate is
  shifting", "What we used", print / PDF layout and a shareable URL (WhatsApp).

## Phase 6: tests and docs

- New tests: `SeasonIndicatorsTest`, `SoilMathTest`, `RotationPlannerTest` (unit); `SeasonProfileTest`,
  `SoilSyncCommandTest`, `FieldApiTest`, `PlanApiTest` (feature). SoilGrids fixtures are saved real responses.
- README rewritten for Field Shift: problem, flow, data, scoring, limitations and the list of `'assumption'` values.

---

# Earlier: from "NASA Morocco" to TERRA SCOPE (Trend Detective)

This file lists everything changed in the app since the original version (the `nasa-morocco-app.rar`
archive). The work focused the app on the NASA Space Apps 2026 challenge
**"Be An Earth System Trend Detective!"**, added the trend analysis that challenge asks for, fixed
existing bugs, and added tests and documentation.

All 33 automated tests pass (`php artisan test`).

---

### At a glance

| | Original app | Now |
|---|---|---|
| **Name** | NASA Morocco | **TERRA SCOPE**: our own brand, with NASA credited as the data source |
| **Focus** | Climate comparison + Space Weather | Climate **trends** (Space Weather removed: no 2026 challenge covers it) |
| **Climate analysis** | Compares two short periods (max 15 years) | **Full record 1981 → 2025**, rate of change per decade, statistical test of whether the change is real |
| **Cities** | 10 (no seeder, no table migration) | **22**, covering the main farming and climate zones |
| **Pages** | Home, Climate Detective, Space Weather | Home, Climate Detective (redesigned), **Trend map** |
| **For farmers** | — | Very hot days, dry days, longest dry spell |
| **If NASA is down** | Page fails (logs showed timeouts and 503s) | **Data is read from the database first**, so the demo keeps working |
| **Tests** | 2 Laravel example tests | **33 real tests** (statistics checked against independent calculations) |
| **Docs** | Default Laravel README | Full project README (EN + FR), method, limitations, Supabase setup |
| **Colours** | Blue/saffron | "Earth and Atlas" palette (sand, terracotta, Majorelle) |

---

## 1. Getting it to run on a new machine

The archive could not run as shipped. These are setup fixes, not features:

- `APP_KEY` was empty in `.env`, so I generated one.
- The Supabase host, user and password were empty in `.env`. For development the app now uses a local
  **SQLite** database. The Supabase settings are kept as a commented block, ready to switch back.
- **The tables the code uses had no migrations** (`cities`, `climate_data`, `space_events`, `alerts`).
  They existed only in Supabase, so the app could not start on a fresh database. I added the missing
  migrations.
- **There was no city seeder**: the city list was empty after `migrate`. `CitySeeder` now creates
  22 cities, and `DatabaseSeeder` calls it (the unused test user was removed).
- On this Windows PC, PHP had no SSL certificates, so every NASA call failed with `cURL error 60`.
  That is a `php.ini` fix on the machine, not in the code, and TLS verification stays **on**. The
  README explains it.

## 2. Removed (to focus the pitch)

- **Space Weather module.** No 2026 challenge covers it, and it was the most fragile part: the logs
  showed DONKI returning 404/503 errors and timing out. I removed:
  - the service, controller, models, view and JS;
  - its routes, CSS and translations;
  - its config entries.

  A new migration drops its tables. The original migration is untouched, because it already ran on
  your machine.
- **Unused Laravel boilerplate**:
  - `welcome.blade.php`, the Vite/Tailwind/npm files and the two example tests;
  - `CLAUDE.md` and `AGENTS.md`, which only held "install Laravel Boost" instructions.
- **`.gitignore`** now also covers `.env`, the SQLite database, logs, the cache, sessions and the
  compiled views.

## 3. The trend detective: new core

- **`TrendAnalyzer`** (new, pure PHP, no packages):
  - **Sen's slope**: the rate of change per decade (°C/decade, mm/decade, %/decade). It is robust to
    one extreme year.
  - **Mann–Kendall test**: is the trend real or just noise? It gives a p-value and a label:
    *strong evidence* (p < 0.01), *evidence* (p < 0.05) or *no clear trend*.
  - **Anomalies** against the 1991–2020 normal (the WMO standard).
- **NASA POWER: full record.** The app now fetches monthly data from 1981 to today in one request.
  It detects the last complete year from the data instead of assuming it.
- **New endpoint `GET /api/trend?city_id=`.** It returns the annual series, anomalies, slope, p-value,
  confidence label, and a plain-language sentence in fr, ar and ary. Example: "Since 1981, Marrakech
  has warmed by about 0.3 °C per decade. This trend is very unlikely to be due to chance." The
  sentence always comes with an honest caveat: a trend describes the past; it does not prove a cause
  or predict the future.

## 4. Climate Detective page redesigned

From top to bottom:

1. City selector.
2. **Two headline cards** (temperature and rainfall trend), each with its value per decade, a
   confidence badge and the plain sentence.
3. **"For farmers" row**: very hot days (≥ 35 °C), dry days (< 1 mm) and the longest dry spell, each
   with its own trend.
4. **"Warming stripes" chart**: one bar per year, coloured blue → red by anomaly. Rainfall uses
   brown → green.
5. **Annual series** with the trend line and the 1991–2020 normal. Tabs switch between the 5 metrics.
6. The original **two-period comparison**, kept as a secondary tool. It now rejects years after the
   last complete year.
7. Source, update date, and a **"How we compute this"** section in the three languages.

## 5. New: trend map (`/map`)

- **Map and colours**:
  - Leaflet map of Morocco with one circle per city, coloured by its temperature trend;
  - a toggle switches to the rainfall trend.
- **Honest style**: cities whose trend is not statistically clear are drawn pale with a dashed
  outline, and a legend explains the colours.
- **Navigation**: hover shows the details, click opens the city in the trend view, and a ranked list
  under the map makes the data readable without the map.
- **Data**: it comes from `GET /api/trends/map`, which reads the database only (never NASA) and is
  cached.

## 6. Demo safety: database first, NASA second

- **New command `php artisan climate:sync`.** It downloads every city's data once and stores it,
  with 3 retries per city:
  - monthly temperature and rain;
  - daily data for the farmer indicators.
- **Pages read from the database.** NASA is only called when a city has no data or data older than
  30 days. If NASA doesn't answer, the older data is still shown.
- **If NASA is down and there is no data**, the API returns a clean, translated error message
  instead of breaking the page.
- The API rate limit was raised to 120 requests per minute per IP, so a demo room sharing one network
  doesn't get blocked.

## 7. Bugs fixed in the original code

- **Comparison charts appeared collapsed.** They were drawn while their block was still hidden.
- **Arabic/Darija layout**:
  - "°C" showed as "C°";
  - the rainfall value overflowed its card;
  - numbers mixed comma and point decimals.
- **Validation errors** showed raw keys like `validation.required`. I added `validation.php` in fr, ar
  and ary, with field names.
- **Comparison years**: you could pick the current, incomplete year, which gave misleading averages.
- **Map header**: the map scrolled over the sticky header (on the new page).

## 8. Quality

- **33 tests** (`tests/`):
  - unit tests for the statistics, checked against independent Python calculations and a
    hand-worked Mann–Kendall example;
  - feature tests for every API, validation errors, the "NASA down" path and `climate:sync`.
- Tests use saved **real** NASA responses (`tests/Fixtures`), so they need no internet.
- All new text is in the **three languages**, with the same keys in each file (116 keys), natural
  Darija, and right-to-left layout checked on every page.
- Code works on both **SQLite** (development) and **PostgreSQL/Supabase** (production).

## 9. Rebrand to TERRA SCOPE

- **New name**: "NASA Morocco" could read as an official NASA product. NASA POWER stays credited as
  the data source, and no NASA logo is used.
  - fr: *Le climat du Maroc, vu de l’espace*
  - ar: *مناخ المغرب كما يُرى من الفضاء*
  - ary: *الجو ديال المغرب، من الفضاء*
- **New palette** inspired by Moroccan landscapes (sand, terracotta, Majorelle blue, saffron, oasis
  green).
  - All colours are CSS tokens in one place.
  - The red/blue data colours are kept for climate data only.
  - Text contrast meets WCAG AA.
- **New home page**: a headline about Morocco's changing climate, one door to the trend page, one to
  the map, and a footer naming the challenge.

---

## What the data shows (useful for the pitch)

- **Temperature**: warming is statistically clear in **19 of 22 cities**. The fastest are Béni Mellal
  and Oujda, at about +0.37 °C per decade.
- **Rainfall**: no clear trend in most cities. Only Laâyoune and Tétouan reach "evidence". This is a
  real result: Moroccan rainfall varies a lot from year to year.

## Files

- **Added**:
  - `app/Services/TrendAnalyzer.php`, `app/Services/FarmIndicators.php`
  - `app/Console/Commands/ClimateSync.php`, `app/Models/ClimateIndicator.php`
  - 3 migrations, `database/seeders/CitySeeder.php`
  - `resources/views/map.blade.php`, `public/js/map.js`
  - `lang/{fr,ar,ary}/validation.php`
  - `tests/` (6 test files + 2 fixtures), `CHANGES.md`
- **Rewritten**:
  - `NasaPowerService.php`, `ClimateController.php`
  - `climate.blade.php`, `home.blade.php`
  - `public/js/climate.js`, `public/css/app.css`
  - `lang/*/ui.php`, `README.md`, `.env.example`
- **Removed**: the Space Weather files (service, controller, `SpaceEvent`/`Alert` models, view, JS)
  and the boilerplate listed in section 2.

## Still to do

1. **Supabase.** Fill in the `pgsql` block in `.env`, then run, in order:
   - `php artisan migrate --force`
   - `php artisan db:seed --force`
   - `php artisan climate:sync`

   It has only been tested on SQLite so far.
2. Set `APP_NAME="TERRA SCOPE"` in your own `.env`.
3. Add the screenshots and the team names to the README.
4. Run `git init` and make a first commit (the `.gitignore` is ready).
5. The live demo needs internet for the charts, the map tiles and the fonts (they load from CDNs).

## How to run

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan climate:sync
php artisan serve        # then open http://127.0.0.1:8000
```

Requires PHP 8.4+ with the `pdo_sqlite`, `pdo_pgsql`, `curl`, `mbstring`, `openssl`, `fileinfo` and
`intl` extensions. See the README for the Windows SSL fix.
