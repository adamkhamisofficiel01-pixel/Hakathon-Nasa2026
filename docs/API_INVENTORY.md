# TERRA SCOPE — API Inventory (Laravel backend)

**Source:** `terra-scope-backend/` at commit `ac45773` · Laravel 13.40.0 · verified 2026-11-15.

**How this was verified:**
- `php artisan route:list` (15 routes).
- Reading every controller and service.
- **Live responses** from `php artisan serve` for Agadir (city 1, data already stored), plus deliberate error requests. Response shapes below come from those live captures, except `land-check` and `POST /api/field`. Calling those would have triggered external downloads, so their shapes are read from code and feature tests and marked *(from code)*.

> **There is no `routes/api.php`.** Every endpoint below is in `routes/web.php`, inside the `SetLocale` middleware group. They carry the full `web` middleware stack: session cookie, CSRF on non-GET requests, and language from the session.

---

## 1. Cross-cutting behaviour (verified)

| Topic | Verified behaviour |
|---|---|
| Locale | From the **session only** (`SetLocale`: `session('locale','fr')`, allowed `fr`, `ar`, `ary`). `Accept-Language: ar` is **ignored** (still French). Calling `GET /lang/ar` with a cookie jar switches all following JSON to Arabic. |
| CSRF | `POST /api/field` without a token returns **419** `{"message":"CSRF token mismatch."}`. |
| CORS | No `config/cors.php`; the framework default applies. A `GET` with `Origin: http://localhost:5173` returns `Access-Control-Allow-Origin: *`. Preflight `OPTIONS /api/plan` returns 204 with `Allow-Methods: GET` and `Allow-Origin: *`. |
| Validation errors | **422** `{"message": "...", "errors": {field: [msg]}}`. Messages are localized (French by default). |
| Upstream failure | **502** `{"message": __('ui.err_api')}` (or `err_plan_data` for the planner). |
| JSON errors | `bootstrap/app.php` renders JSON for `api/*` or `expectsJson()`. With `APP_DEBUG=true` (current `.env`), errors **include `exception`, `file`, `line` and the trace** (seen on the 419). |
| Throttling | `throttle:120,1` per IP for GET APIs; `throttle:10,1` for `POST /api/field`. |
| Caching | File cache, 24 h (`config/nasa.php` `cache_climate`). Keys: `trends-map`, per-city series, `season-profile:{id}`. Cleared per city by `NasaPowerService::forget()` after a sync. These caches hold numbers only; text is localized after reading. |
| Timeouts | NASA on-demand 20 s per dataset (`ON_DEMAND_TIMEOUT`), SoilGrids on-demand, Open Topo Data 15 s. `POST /api/field` and land-check-by-point call `set_time_limit(90)`. |
| Payload size | `/api/plan` ≈ **110 KB** (2,026 rejected sequences listed); `/api/trend` ≈ 15 KB; `/api/trends/map` ≈ 3.4 KB. |

---

## 2. JSON endpoints

### 2.1 `GET /api/location`
| | |
|---|---|
| Controller | `FieldController@location` |
| Services | `NasaPowerService::ensureData`, `hasSeasonData`, `syncIndicators`; `SoilGridsService::present` |
| Validation | `city_id: required|integer|exists:cities,id` |
| Side effects | If the city has no climate data, **one on-demand NASA download** (seen: 6.8 s for Agadir on first call) |
| Errors | 422 (validation), 502 (NASA unreachable) |
| Frontend consumer | Planner step 1 (preset city), Land Check step 1 |

Response (live):
```json
{
  "city": { "id": 1, "name": "Agadir", "lat": 30.4278, "lon": -9.5981, "is_preset": true },
  "soil": null,
  "fallback": null
}
```
When soil is stored, `soil` comes from `SoilGridsService::present()` *(from code)*:
```json
{ "texture": "loam", "texture_group": "medium", "clay": 0, "sand": 0, "silt": 0, "ph": 7.9, "soc": 0,
  "nitrogen": 0, "organic_matter": "low|medium|high", "om_percent": 1.4,
  "sample": { "lat": 0, "lon": 0 }, "source": "SoilGrids 250 m", "fetched_at": "YYYY-MM-DD" }
```
`city.name` is localized: the Arabic name in ar/ary; non-preset points become "Point 31.50, −8.13".

### 2.2 `POST /api/field`
| | |
|---|---|
| Controller | `FieldController@field` |
| Services | `FieldLocator::inBounds`, `cellFor` (snaps to 0.5° × 0.625°), `nearestPreset`; `NasaPowerService`; `SoilGridsService::sync(onDemand, lat, lon)` |
| Body | `lat: required|numeric|between:-90,90`, `lon: required|numeric|between:-180,180` |
| Extra check | Morocco bounding box (lat 20.7–36.0, lon −17.2 to −0.9), else 422 `{message: err_bounds, errors: {lat: [...]}}` |
| Side effects | **Creates a `cities` row** (`is_preset=false`) for a new grid cell. Up to 3 external downloads (NASA monthly, NASA daily, SoilGrids), up to ~60–90 s. Deletes the row again if NASA fails for a new cell. |
| Fallback | NASA fails → payload of the **nearest preset city** + `fallback: {notice}` |
| Errors | 419 (no CSRF token — **blocks a cross-origin SPA today**), 422, 429 (more than 10 per minute), 502 |
| Throttle | 10/min/IP |
| Frontend consumer | Planner step 1 (map pin / "my location"), Explore map point selection (new) |

Response: same shape as `/api/location`, with `fallback: { "notice": "..." }` or `null` *(from code + `FieldApiTest`)*.

### 2.3 `GET /api/plan`
| | |
|---|---|
| Controller | `PlanController@plan` |
| Services | `NasaPowerService::seasonProfile` (cached), `SoilMath::organicMatterClass`, `RotationPlanner::plan`, `PlanPresenter::present` |
| Side effects | On-demand NASA download if the city has no data |
| Errors | 422, 502 (`err_api`, or `err_plan_data` if `season_rain` or `spring_heat_days` is missing) |
| Frontend consumer | **Crop Rotation Planner** results |

Query parameters (validation rules from code):

| Param | Rule | Default / note |
|---|---|---|
| `city_id` | required, integer, exists | — |
| `texture` | nullable, in `SoilMath::TEXTURES`: `sand, loamy_sand, sandy_loam, loam, silt_loam, silt, sandy_clay_loam, clay_loam, silty_clay_loam, sandy_clay, silty_clay, clay` | null |
| `ph` | nullable, numeric 3–11 | rounded to 0.1 |
| `om` | nullable, `low|medium|high` | — |
| `om_pct` | nullable, numeric 0–20 | lab result; overrides `om` |
| `soil_source` | nullable, `soilgrids|farmer|mixed|none` | derived when absent |
| `last`, `before` | nullable, crop key or `other` | previous two crops |
| `irrigated` | nullable, boolean | false |
| `w_soil`, `w_water`, `w_stability` | nullable, integer 0–100 | 50 each |

Crop keys (verified in the live `crops` object): `durum_wheat, soft_wheat, barley, oats, chickpea, lentil, faba_bean, field_pea, vetch_oat, rapeseed, fallow, sugar_beet, maize, alfalfa` (the last 3 are `irrigated_only`).

Response (live, keys verified; strings shortened):
```text
city            {id, name, lat, lon, is_preset}
seasons         ["2026–2027", "2027–2028", "2028–2029"]
inputs          {texture, ph, organic_matter, soil_source, history:[last,before], irrigated, weights:{soil,water,stability}}
crops           {<key>: {name, family, family_name, color: "fam-cereal|fam-legume|fam-brassica|fam-fallow|fam-root", irrigated_only, calendar|null}}  (14)
rotations[3]    {rank, sequence:[k,k,k], score, criteria:{soil,water,resilience,stability},
                 scenarios:{dry,normal,hot}, range:[min,max], explanation:[string],
                 water:[string|null ×3], carryover:[string], confidence:{level,label,text,assumptions:[path]}}
why_not         {<key>: {name, text}}
rejected        {count, items:[{s:[k,k,k], r:[reasonIndex]}], reasons:[string]}
accepted_count  int
climate         {season_rain|spring_heat_days|frost_days: {title, recent, baseline, slope, trend, confidence,
                 confidence_label, recent_value, baseline_value}}
caveat          string
```
Every `explanation`, `why_not.text`, `reasons`, `label` and `title` is **already a localized sentence** (fr/ar/ary).

### 2.4 `GET /api/trend`
| | |
|---|---|
| Controller | `ClimateController@trend` |
| Services | `NasaPowerService::series` (cached), `indicators`; `TrendAnalyzer::analyze` (Sen's slope, Mann–Kendall, anomalies vs 1991–2020) |
| Validation | `city_id: required|integer|exists:cities,id` |
| Side effects | `series()` may download NASA monthly data when missing |
| Errors | 422, 502 (also when there are fewer than 10 years of data) |
| Frontend consumer | **Climate Detective** |

Response (live):
```text
city         {id, name}
period       {from: 1981, to: 2025}
baseline     {from: 1991, to: 2020}
temperature  {unit:"°C", series:[{year,value}], anomalies:[{year,value}], baseline_mean, slope_per_year, intercept,
              slope_per_decade, pct_per_decade, p_value, mk_z, confidence:"strong|evidence|none", confidence_label, sentence}
precipitation  same shape, unit "mm"
indicators   {hot_days|dry_days|max_dry_spell: same shape + recent_mean, recent_from, recent_to}  | null if daily data never synced
caveat, source, updated ("YYYY-MM-DD")
```
Confidence enum (verified in `TrendAnalyzer::confidence()`): `strong` (p < 0.01), `evidence` (p < 0.05), `none` (otherwise or p unknown). The same enum is used in `/api/trends/map` and in the planner's `climate` block.

### 2.5 `GET /api/trends/map`
| | |
|---|---|
| Controller | `ClimateController@map` |
| Services | `NasaPowerService::series(city, allowFetch: false)`, `TrendAnalyzer` |
| Parameters | none |
| Side effects | **None** (DB only), cached 24 h as `trends-map` |
| Frontend consumer | **Climate Trend Map**; possible Explore map layer |

Response (live, 22 preset cities):
```text
cities[] {id, name (localized after cache), region, lat, lon,
          period {from,to} | null,
          temperature {slope_per_decade, p_value, confidence} | null,
          precipitation {pct_per_decade, slope_per_decade, p_value, confidence} | null}
source   "NASA POWER – T2M, PRECTOTCORR"
```
Cities without synced data come back with `period/temperature/precipitation = null` (21 of 22 in the current local DB).

### 2.6 `GET /api/land-check`
| | |
|---|---|
| Controller | `LandCheckController@api` (shares `build()` with the Blade page) |
| Services | `NasaPowerService`, `SoilGridsService`, `TerrainService` (on-demand Open Topo Data), `FireHistoryService::around` (DB), `VegetationService::stored` (DB), `RotationPlanner` ×2 (rainfed and irrigated, neutral weights), `LandCheckService::report`, `Evapotranspiration` |
| Validation | `city_id: required_without:lat|integer|exists`; `lat: required_without:city_id|numeric|-90..90`; `lon: required_with:lat|numeric|-180..180`; `ha: required|numeric|between:0.1,1000` (`config/land_check.php` `hectares`); `irrigated: nullable|boolean`; plus the Morocco bounding box |
| Side effects | `lat/lon` variant: **creates a `cities` row and downloads NASA + SoilGrids from a GET**. Any variant: may call Open Topo Data once if terrain is missing. |
| Errors | 422 (verified: 3 errors when called without parameters), 502 |
| Throttle | 120/min (not the stricter 10/min, even though it can create rows) |
| Frontend consumer | **Land Check** (entrepreneur / land-buyer section) |

Response top level *(from code: `LandCheckController@api` + `LandCheckService::report`)*:
```text
location    {id, name, lat, lon, is_preset, nearest_preset, distance_km}
query       {city_id, ha, irrigated}
report      {mode, hectares,
             summary {class: S1|S2|S3|N|null, crop, limiting, factors, best_class, by_class, opportunities, confidence {level, reasons:[{code,…}]}},
             soil {texture, texture_group, clay, sand, silt, ph, soc, om_percent, organic_matter, nitrogen, k_factor, ph_band, sample, source, fetched_at} | null,
             terrain {elevation, slope_pct, sample, source, fetched_at, class} | null,
             fire | null, vegetation | null, erosion | null,
             climate {temperature, season_rain, spring_heat_days, frost_days},
             water {drought, wetness, irrigation, heavy_rain},
             crops {…per crop, per mode…}, rotations [{sequence, score, confidence}],
             not_assessed [codes], assumptions [config paths]}
labels      {class, limiting, confidence}   ← the only localized strings; the rest is codes + numbers
planner_url string (route('planner', ['city' => id]) — a Blade URL)
```
⚠️ Unlike `/api/plan`, this endpoint returns mostly **codes**, and the sentences are rendered by `land-check.blade.php` using `lang/*/ui.php` keys (`lc_*`). A React port has to translate these codes on the client, or the backend has to add a presenter. The exact inner shape of `fire`, `vegetation`, `erosion`, `water.*` and `crops` is **UNKNOWN to the field level** in this audit; read `LandCheckService` methods 233–560 and `LandCheckTest` before building the UI.

---

## 3. Non-JSON routes (Blade / system)

| Method | URI | Controller | Purpose | Keep? |
|---|---|---|---|---|
| GET | `/` | PageController@home | Blade home | Until React parity |
| GET | `/planner` | PageController@planner | Blade planner (`?city=` preselect; shared plan URLs `?city=…&plan=1`) | Redirect later (share links) |
| GET | `/climate-detective` | PageController@climate | Blade climate (`?city=`, default Agadir) | Redirect later |
| GET | `/map` | PageController@map | Blade trend map | Redirect later |
| GET | `/land-check` | LandCheckController@page | Blade land check (server-rendered report; `share_url`) | Redirect later |
| GET | `/lang/{locale}` | PageController@lang | Sets session locale, redirects to Referer | Blade only |
| GET | `/up` | framework | Health check | Keep (monitoring) |
| GET | `/storage/{path}` | framework (local disk serve) | Signed local file serving | Framework default; unused by the app |
| PUT | `/storage/{path}` | framework (local disk upload) | Signed upload | Framework default; unused; review before production |

## 4. Console commands (data layer, not HTTP)

| Command | Service | External source | Notes |
|---|---|---|---|
| `climate:sync [--city=] [--monthly-only]` | NasaPowerService, FarmIndicators | NASA POWER | Scheduled **monthly** (`routes/console.php`) |
| `soil:sync [--city=] [--force] [--pause=]` | SoilGridsService | ISRIC SoilGrids | One-off; urban-mask fallback |
| `terrain:sync` | TerrainService | Open Topo Data SRTM 30 m | 2 s pause per call |
| `fires:import` | (command + DB) | FIRMS CSV in `storage/app/firms/` | Manual download |
| `vegetation:sync [--city=]` | VegetationService | ORNL MODIS | ~20 min per location, resumable |

## 5. Endpoints that do NOT exist (verified absent)

| Needed by React | Status |
|---|---|
| List of preset cities as JSON | **Absent**. The Blade controllers pass `$cities` to views. `/api/trends/map` lists the 22 presets, so it is usable as a stop-gap |
| Crop catalogue alone | **Absent**. Only embedded in `/api/plan` (`crops`) |
| Enumerations (textures, OM classes, bounds, defaults, locales) | **Absent**. Constants in `SoilMath`, `FieldLocator`, `config/crops.php`, `config/nasa.php` |
| Region-level aggregates (12 regions) | **Absent** |
| Projects / entrepreneur data | **Absent** (frontend-only static data) |
| Reports / export (PDF, CSV) | **Absent**. Only browser print CSS in Blade (`@media print` in `app.css`) |
| Authentication / users | **Absent**. `users` table and model exist but are unused |
| Versioned API (`/api/v1`) | **Absent** |

## 6. Test coverage of the API (from `tests/Feature`)

`FieldApiTest`, `PlanApiTest`, `TrendApiTest`, `MapApiTest`, `LandCheckTest`, `TerrainTest`, `FireHistoryTest`, `VegetationTest`, `SeasonProfileTest`, `ClimateSyncCommandTest`, `SoilSyncCommandTest`. Together with 9 unit suites: **131 tests, all passing** (Phase 0). The HTTP fixtures are recorded real responses (`tests/Fixtures`), so no network is needed.
