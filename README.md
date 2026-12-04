# TERRA SCOPE

> **One folder, one command.** Laravel (backend + JSON API) and React (web interface) live together in this
> folder. Laravel serves both: `http://127.0.0.1:8000/` is the React interface, `/api/v1/*` is the API.

## Quick start (Windows, macOS or Linux)

Prerequisites: PHP 8.4+, Composer, Node.js 20+ (or Bun).

```sh
composer install                      # PHP dependencies (vendor/)
copy .env.example .env                # macOS/Linux: cp .env.example .env
php artisan key:generate
npm --prefix frontend install         # React dependencies (first time only; `bun install` also works)
npm run build                         # builds the React interface into public/ (already built in the zip)
php artisan serve                     # http://127.0.0.1:8000
```

The zip already contains the built interface (`public/app.html`, `public/assets/`) and the local database
(`database/database.sqlite`), so on Windows you can also just double-click **`start-terra-scope.bat`** after
`composer install` and `copy .env.example .env` + `php artisan key:generate`.

## Folder layout

| Path | What it is |
| --- | --- |
| `app/`, `routes/`, `config/`, `database/`, `lang/`, `tests/` | **Laravel backend**: JSON API `/api/v1/*`, NASA POWER / SoilGrids / NDVI sync, legacy API `/api/*` |
| `frontend/` | **React web interface** (Vite + TanStack Router + Tailwind): sources, tests, `package.json` |
| `public/` | Web root. `index.php` (Laravel) + the **built React interface**: `app.html`, `assets/`, `data/` |
| `resources/views/` | Legacy Blade interface, now under **`/legacy`** |
| `docs/`, `extras/` | Integration docs; presentation and pitch material |

## Routes

| URL | Served by |
| --- | --- |
| `/`, `/planifier`, `/climat`, `/explore`, `/diagnostic`, `/diagnostic-immobilier`, `/a-propos` | React (Laravel returns `public/app.html`, React draws the page) |
| `/api/v1/*` | Laravel JSON API used by React (stateless, language per request) |
| `/api/*` | Legacy session-based API (used by the `/legacy` pages) |
| `/legacy`, `/legacy/planner`, `/legacy/climate-detective`, `/legacy/map`, `/legacy/land-check` | Previous Blade interface |

## Development

```sh
php artisan serve --port=8000         # terminal 1: Laravel API
npm --prefix frontend run dev         # terminal 2: React with hot reload on http://localhost:8080 (/api is proxied to :8000)
```

After changing anything in `frontend/`, run `npm run build` to refresh the version Laravel serves on port 8000.
Tests: `php artisan test` (153 backend tests) and `npm --prefix frontend test` (90 frontend tests).

---

Crop rotations for a changing climate: NASA Earth observations + local soil data → a transparent rotation
planner for Moroccan farmers.

**NASA Space Apps Challenge 2026 — Field Shift: Adapting Farms with NASA Data**

A trilingual web app (French, Modern Standard Arabic, Moroccan Darija) that helps smallholder farmers in Morocco
explore crop rotations that strengthen soil health and hold up in a climate that is getting hotter and drier.

> 🇫🇷 **Résumé en français** — voir [plus bas](#résumé-en-français).

---

## The problem

Most Moroccan field crops are rainfed: durum and soft wheat, barley, chickpea, lentil and faba bean, grown from
autumn rain. Many fields go cereal after cereal, which mines soil nitrogen and builds up diseases. Meanwhile the
climate is shifting. In our NASA POWER data (seasons 1981–2026, 22 locations):

- **Spring heat at flowering** (days ≥ 32 °C in March–May) is rising with statistical evidence in **14 of 22**
  locations, fastest in the inland grain belt: Meknès, Fès, Khouribga and Marrakech, about **+2.3 to +2.6 days
  per decade**. In Meknès the last 10 seasons averaged 12.9 such days, against 7.9 in 1991–2020.
- **Season rain** (Sep–May) was lower in the last 10 seasons than in 1991–2020 in **16 of 22** locations (Oujda
  −28 %, Agadir −23 %), but it varies so much from year to year that no trend is statistically clear except at
  Tétouan. Planning for the bad years matters more than planning for the average.

The farmer's question is simple, and no free tool answers it with their own data:

> "On my field, with my soil and the climate that is shifting, which crop rotation should I consider for the next
> 3 seasons, and why?"

## Who it is for

- **Smallholder farmers**, mostly rainfed, in Darija or French, on a phone, with a plan they can print or send on
  WhatsApp.
- **Extension agents** (ONCA) and **students**: every number has a cited source, and every rejected rotation shows
  the rule that excluded it.

## User flow

1. **Field.** Pick the nearest of 22 preset cities, tap your field on the map, or use "my location". A new point is
   snapped to the NASA POWER grid cell and its 40+ years of data are downloaded (20–40 s, once).
2. **Soil.** Texture, pH and organic matter are pre-filled from ISRIC SoilGrids and are **editable**. Each value
   shows its source ("SoilGrids 250 m" or "you"). Lab results (pH, % organic matter) can be entered.
3. **Last crops and priorities.** The last two crops, rainfed or irrigated, and three sliders: *soil health*,
   *water / drought safety*, *stability in bad years*.
4. **Results.**
   - **3 rotations**: crop chips per season (coloured by family), a score out of 100, four criterion bars, the
     dry / normal / hot-year range, 2–4 plain sentences built from the real drivers, a confidence badge and
     "Why not X?" links.
   - **"Your field's climate is shifting"**: season rain, spring heat days and frost days, last 10 seasons against
     1991–2020, with the trend.
   - **"What we used"**: the data, the sources of the crop values, and the "decision aid, not advice" caveat.
   - **Sharing**: a print / save-as-PDF layout and a shareable URL (all inputs are in the query string).
5. **My zone's climate** (`/legacy/climate-detective`) shows the evidence the planner uses: 45-year trends with
   Sen's slope and the Mann–Kendall test. The **map** (`/legacy/map`) compares the 22 cities and opens the planner from any
   of them.

| Screen | URL |
|---|---|
| Home | `/` |
| Rotation planner | `/legacy/planner` (`?city=ID&…&plan=1` reopens a shared plan) |
| My zone's climate | `/legacy/climate-detective?city=ID` |
| Trend map | `/legacy/map` |

_Screenshots: add them before submission._

## Data sources

### NASA POWER (climate, soil moisture)

[NASA POWER](https://power.larc.nasa.gov/) point API, community `AG`, no API key.

| Parameter | Meaning | Resolution used |
|---|---|---|
| `T2M` | Air temperature at 2 m (°C) | monthly, 1981 → today |
| `PRECTOTCORR` | Precipitation, bias-corrected (mm/day) | monthly and daily |
| `GWETROOT` | Root-zone soil wetness (0–1) | monthly |
| `GWETTOP` | Surface soil wetness (0–1) | monthly (stored, for later use) |
| `T2M_MAX` | Daily maximum temperature (°C) | daily |
| `T2M_MIN` | Daily minimum temperature (°C) | daily |

Checked against the live API (13–14 Nov 2026): the full record comes back in one request; the fill value is
`-999`; `GWETROOT` and `GWETTOP` are served by the AG community for Morocco.

**Growing-season indicators** (per harvest year, stored in `climate_indicators`):

| Indicator | Definition | Threshold source |
|---|---|---|
| `season_rain` | rain from 1 Sep to 31 May (the rainfed cereal season) | — |
| `spring_heat_days` | days with `T2M_MAX ≥ 32 °C` in March–May (flowering, grain filling) | Porter & Gawith (1999), wheat anthesis ≈ 31 °C, rounded |
| `frost_days` | days with `T2M_MIN ≤ 0 °C` in Dec–Feb | ETCCDI index FD |
| `season_dry_spell` | longest run of days `< 1 mm` in Nov–Mar | ETCCDI index CDD |
| `season_gwetroot` | mean root-zone wetness, Nov–Apr | — |

A season with a missing day is skipped for that indicator, never filled in. `NasaPowerService::seasonProfile()` gives,
for each indicator: the median, the bad-year value (20th percentile for rain and wetness, 80th for heat, frost and
dry spell), the last-10-season mean against the 1991–2020 mean, and the Sen's slope / Mann–Kendall trend.

### ISRIC SoilGrids (local soil)

[SoilGrids v2.0](https://soilgrids.org/) (250 m, licence **CC-BY 4.0**), REST endpoint
`rest.isric.org/soilgrids/v2.0/properties/query`: `clay, sand, silt, soc, phh2o, nitrogen` at `0-5, 5-15, 15-30 cm`.

- Units are converted with each layer's own `unit_measure.d_factor` from the response, and 0–30 cm means are
  depth-weighted (5, 10 and 15 cm).
- The USDA texture class is derived from clay / sand / silt (12 classes).
- Organic matter % = SOC × 1.724 (Van Bemmelen factor; Pribyl 2010).
- **City centres are masked by SoilGrids (urban)**, so `soil:sync` tries points ≈ 5 km, then ≈ 10 km, N / E / S / W,
  and records where the sample was taken. A field pin is sampled at the clicked point.

### Crop values

All agronomic numbers live in [`config/crops.php`](config/crops.php), with a source per value:

- [FAO Ecocrop](https://ecocrop.apps.fao.org/) data sheets (read 14 Nov 2026; one link per crop in the config):
  absolute pH range, absolute minimum annual rainfall (used as the rainfed minimum of the Sep–May season), soil
  texture, killing temperature in early growth;
- Brouwer & Heibloem (1986), *FAO Irrigation Water Management Training Manual No. 3*, Table 13: seasonal crop water
  needs (irrigated mode);
- Porter & Gawith (1999), *Eur. J. Agron.* 10:23–36: wheat heat threshold at flowering;
- Morrison & Stewart (2002), *Crop Science* 42:797–803: rapeseed heat stress at flowering;
- Peoples et al. (2009), *Symbiosis* 48:1–17: nitrogen fixation by crop legumes.

Crops: durum wheat, soft wheat, barley, oats, chickpea, lentil, faba bean, field pea, vetch–oat forage, rapeseed,
fallow; irrigated only: sugar beet, maize, alfalfa.

## How the scoring works (simply)

The planner ([`app/Services/RotationPlanner.php`](app/Services/RotationPlanner.php)) is plain PHP with no
randomness and no machine learning. It is unit-tested.

1. **Every 3-season sequence** of the 14 options is generated (14³ = 2,744).
2. **Hard rules** reject a sequence, and the reason is kept and shown:
   - a crop outside its pH range (Ecocrop ± 0.5) or its soil texture;
   - an irrigated-only crop on a rainfed field;
   - more than 2 cereals in a row, counting your last two crops;
   - the same legume twice in a row (or the same oilseed / beet twice in a row);
   - more than one fallow.
3. **Four criteria, 0–100 each:**
   - **Soil health**: + legumes (nitrogen), + crop residue, + more crop families, + breaking a cereal run,
     + fallow or forage cover on a low organic-matter soil; − the same family twice in a row, − the same legume or
     oilseed twice in 3 seasons.
   - **Water / drought safety**: for each crop, the share of the 45 historical seasons whose Sep–May rain reached
     the crop's rainfed minimum. The last 10 seasons count double, so the shift shows. A season slightly short of
     rain (≥ 85 %) still counts when root-zone wetness (`GWETROOT`) was above its median. On an irrigated field this
     criterion becomes the estimated irrigation need (crop water need − median season rain).
   - **Climate-shift resilience**: penalties when conditions that hurt the crop got worse in the last 10 seasons
     than in 1991–2020: more spring heat days for heat-sensitive crops (flowering threshold ≤ 32 °C), more frost
     days for frost-sensitive ones, less rain, longer dry spells. A shift without statistical evidence counts half.
   - **Stability**: the plan is replayed in a **dry year** (20th-percentile rain), a **normal year** and a
     **hot spring** (80th-percentile heat days), all taken from the real record. The criterion is the worst of the
     three; the card shows all three.

   A fallow is neutral for water, resilience and stability (it is neither a risk nor a harvest); it only counts in
   soil health.
4. **Your sliders weight the criteria**: soil health → soil; water → water; stability → resilience and stability.
   The 3 best rotations are shown, each starting with a different crop, so you have three real options for this
   autumn.
5. **Explanations** are built from the actual drivers (cereal break, nitrogen, how many seasons had enough rain,
   heat trend, recent drop in rain).
6. **Confidence**: **high** when every value used has a published source; **medium** when an `'assumption'` value
   is involved (the card names which); **low** when the soil came from neither SoilGrids nor you.

The point values of each criterion (e.g. +12 per legume) are **design weights** of this decision aid, not
measurements. They are grouped in `config/crops.php` → `scoring` so they can be discussed and changed.

## Limitations

- **Rule-based, not a yield model.** TERRA SCOPE never predicts yields, prices or revenues. Local varieties, sowing
  dates, fertilisation, weeds and the farmer's own experience matter more than any score.
- **Climate cells of about 50 km** (NASA POWER, 0.5° × 0.625°). They are gridded satellite and model estimates, not
  station measurements, and do not resolve relief or local irrigation.
- **Soil at 250 m** (SoilGrids) is a statistical prediction. It can be wrong for a given field; that is why every
  value is editable. City-centre values come from nearby farmland (5–10 km).
- **Global crop ranges.** Ecocrop ranges are global; Moroccan varieties can do better or worse.
- **A trend describes the past.** It does not prove a cause and is not a forecast.

### Values tagged `'assumption'` (to check with INRA Maroc / ONCA)

| Where | Value | Why |
|---|---|---|
| `rules.ph_tolerance` | ± 0.5 pH around the Ecocrop range | Ecocrop ranges are global; SoilGrids pH uncertainty; barley, oats and rapeseed grow on Morocco's calcareous soils above their Ecocrop maximum |
| `rules.max_consecutive_cereals` | 2 | project rule (break cereal monoculture) |
| `rules.max_fallows` | 1 in 3 seasons | a plan should still produce 2 harvests |
| `rules.heat_sensitive_up_to` | flowering threshold ≤ 32 °C | which crops spring heat days harm |
| `rules.frost_sensitive_from` | killing temperature ≥ −1 °C | which crops frost days harm |
| `soil.organic_matter` classes | < 1 % low, 1–2 % medium, > 2 % high | typical Moroccan cropland topsoils |
| `soil.texture_groups` | USDA classes → Ecocrop light / medium / heavy | Ecocrop gives no USDA limits |
| barley, oats `heat_flowering` | 31 °C | wheat value (Porter & Gawith 1999) reused |
| chickpea `heat_flowering` | 35 °C | literature (e.g. Devasirvatham et al. 2012), to check |
| lentil `heat_flowering` | 32 °C | no source found |
| faba bean, field pea, vetch–oat `heat_flowering` | 30 °C | no source found |
| sugar beet, maize `heat_flowering` | 35 °C; alfalfa 40 °C | spring heat counted as tolerated (root / summer / forage crops) |
| durum wheat, lentil, faba bean, maize `frost_kill` | 0 °C | no value on their Ecocrop sheet |
| maize `textures` | all | no texture entry on the Ecocrop sheet |
| every crop `residue` | low / medium / high | qualitative, no source |
| every crop sowing / harvest months | — | typical Moroccan calendar, to check with ONCA crop sheets |
| vetch–oat `kc` | 0.4 / 1.15 / 0.9 | no vetch row in FAO-56 Table 12; legume group values, cut green |

The DOIs of the journal articles above were written from the references; the Ecocrop links were opened one by one.

## Land check before buying (small optional tool)

A one-page **agricultural screening** of a place someone is thinking of buying (`/legacy/land-check`, linked discreetly from
the home page, the planner results and the footer). It never says "buy" or "don’t buy" and never gives a 0–100 grade.

- **Inputs:** the planner’s field picker (preset city or map pin), an area in hectares (0.1–1,000), rainfed or
  irrigation planned. The URL (`/legacy/land-check?city_id=…&ha=…&irrigated=…`) is the shareable link; `/api/land-check` returns JSON.
- **Method:** FAO (1976) *A Framework for Land Evaluation* classes S1 / S2 / S3 / N per factor (soil pH, texture, organic
  matter, season rain or irrigation need, drought frequency, spring heat, frost), using the crop ranges of
  `config/crops.php` and the planner’s hard filters. A crop’s class is its **worst** factor (law of the minimum).
  The summary shows the class for rainfed winter cereals, the most limiting factor, 2–3 strengths and a
  data-confidence badge with its reasons. The 3 rotations are the planner’s own result (neutral priorities).
- **Data:** only what the app already stores — [NASA POWER](https://power.larc.nasa.gov/) (public, ≈ 50 km) and
  [ISRIC SoilGrids v2.0](https://soilgrids.org/) (CC-BY 4.0, 250 m). Drought frequency = share of seasons with less than
  75 % of the 1991–2020 median rain, for 1991–2020 and the last 10 seasons.
- **Water (FAO-56):** irrigation need per crop = Σ max(0, Kc × ET₀ − effective rain) over the crop's months,
  for every season since 1991; the median season and a dry season (1 in 5) are shown in mm and in m³ for the area
  (mm × 10 × ha), rounded, as a range. ET₀ is FAO-56 Penman–Monteith from monthly NASA POWER `T2M_MAX`/`T2M_MIN`
  (means of the daily values), `RH2M`, `WS2M`, `ALLSKY_SFC_SW_DWN` and the cell elevation; Hargreaves when one is
  missing (about 1 % of months in November 2026: the latest months NASA has not published yet). Kc: FAO-56 Table 12 (`config/crops.php`).
  Effective rain: USDA-SCS (FAO CROPWAT). It ignores soil water stored from winter rain, so it is an upper estimate.
  Heavy-rain days (daily rain ≥ 30 mm) are shown as *heavy rainfall exposure, not flood risk*.
- **Terrain and erosion:** elevation and slope from [NASA SRTM 30 m via Open Topo Data](https://www.opentopodata.org/datasets/srtm/)
  (public; limits checked 2026-11-14: 100 locations per call, 1 call/s, 1,000 calls/day): one call with a 3×3 grid
  30 m apart around the SoilGrids sample point, Horn (1981) slope, stored in `terrain_profiles`. SRTM is a surface
  model (buildings and trees included) with a few metres of vertical error, so city points look rougher and slopes
  below ~3 % are uncertain. Soil erodibility K: Williams (1995) EPIC equation (original 0.0256 coefficient; the SWAT+
  docs print 0.256). *Erosion potential on bare soil* = points for K, slope and heavy-rain exposure — an indicator,
  **not** a RUSLE soil-loss estimate (no cover, practice or slope-length factors).
- **Fire history:** [NASA FIRMS](https://firms.modaps.eosdis.nasa.gov/download/) active fire detections (public; VIIRS S-NPP
  375 m from 2012, MODIS C6.1 1 km 2001–2011), counted per year within 2 km and 10 km of the point. *Thermal anomalies,
  agricultural burning included — not a wildfire risk model.* FIRMS is never called by the app: a teammate requests the
  Archive Download CSV files for Morocco and runs `php artisan fires:import` (files in `storage/app/firms/`). Kept: archive
  `type` 0 (vegetation fire; gas flares and other static sources skipped), not low confidence. Empty table → “not assessed”.
- **Vegetation history (optional):** *“Has this place looked cultivated or vegetated in past years?”* MODIS MOD13Q1 NDVI
  (250 m, 16-day) from the [ORNL DAAC Land Product Subsets API](https://modis.ornl.gov/data/modis_webservice.html), last 10
  Sep–Aug seasons at the same farmland point: median seasonal curve, latest season, and the share of seasons with a clear
  growing-season peak (or “green all year”). A hint about past land use, not proof. The API serves at most 10 dates per
  request and took ~1 minute per request (with 503 outages) on 2026-11-14, so it is fetched only by
  `php artisan vegetation:sync` (resumable, ~20 min per location), never during a page load; without data the block says so.
- **Not assessed, and why:** groundwater (GRACE is ~300 km), water rights, **salinity** (not in SoilGrids), title,
  access, markets, land prices, building permits, and **flood risk** (no reliable parcel-level hazard data for Morocco
  without raster tooling). The report lists these, a checklist (lab test with EC, ABH, wells, ANCFCC, dry-season visit,
  ONCA) and a mandatory groundwater warning.
- **Setup:** `php artisan climate:sync` (fetches the ET₀ parameters), then `php artisan soil:sync` and
  `php artisan terrain:sync` (slope at the soil sample point; pauses 2 s between calls). A new map point is fetched
  once on demand (≤ 15 s); if Open Topo Data is down or over its limit, relief and erosion show “not assessed”.
  Fire history: download the FIRMS archive CSV files for Morocco, put them in `storage/app/firms/`, run
  `php artisan fires:import` (re-running it adds nothing twice). Vegetation: `php artisan vegetation:sync --city=…`
  (slow; run it for the demo locations ahead of time).
- **Boundaries:** `config/land_check.php`; every value has a source or the `assumption` tag (listed in `CHANGES.md`).

## Run it locally

Requirements: PHP 8.4+ with `pdo_sqlite`, `pdo_pgsql`, `curl`, `mbstring`, `openssl`, `fileinfo`, `intl`, plus
Composer. No Node.js or build step.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed       # creates database/database.sqlite and the 22 cities
php artisan climate:sync         # NASA POWER, every city (~2 min)
php artisan soil:sync            # SoilGrids, every city (~5–10 min: it pauses between calls)
php artisan serve                # http://127.0.0.1:8000
```

- `climate:sync --city=Agadir` syncs one city; `--monthly-only` skips the daily download.
- `soil:sync --city=Rabat --force` refetches one city; `--pause=12` sets the seconds between SoilGrids calls.
- Tests: `php artisan test`. They use in-memory SQLite and saved real NASA POWER and SoilGrids responses in
  `tests/Fixtures`, so they need no network.

**Windows, `cURL error 60`:** a fresh PHP has no CA certificates. Download
[`cacert.pem`](https://curl.se/docs/caextract.html) and set `curl.cainfo` and `openssl.cafile` in `php.ini`. Never
disable TLS verification in the code.

## Demo safety: database first

- **Pages never wait for NASA or SoilGrids when data is stored**, however old. Only `climate:sync` (monthly, via the
  scheduler) refreshes NASA data; `soil:sync` fills soil once.
- A location with no data at all (a new field pin) gets **one** download attempt per dataset, with a 20 s timeout and
  no retries. If NASA fails, the nearest preset city is used with a notice. If SoilGrids fails, the farmer enters the
  soil.
- `POST /api/field` is throttled to 10 per minute per IP; other APIs to 120 per minute.
- Run `climate:sync` **and** `soil:sync` before the demo.

## Deploying on Supabase (production)

1. In `.env`, switch to the commented `pgsql` block (Supabase > Connect). Use `DB_SSLMODE=require`, and the
   **Session pooler** host if your network has no IPv6.
2. `php artisan migrate --force`, then `php artisan db:seed --force`.
3. `php artisan climate:sync` and `php artisan soil:sync` once.
4. **Scheduler:** `routes/console.php` runs `climate:sync` monthly. Add one cron entry on the server:
   `* * * * * cd /path/to/terra-scope && php artisan schedule:run >> /dev/null 2>&1`
   (or run `php artisan schedule:work` in a process manager).
5. Keep `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`: no Redis or queue worker needed.
6. A new field pin may take up to ~60 s (three downloads). `POST /api/field` raises PHP's time limit to 90 s; if your
   host forbids `set_time_limit`, set `max_execution_time = 90` for the web PHP.

All migrations and queries work on SQLite and PostgreSQL; upserts are chunked under both bind-parameter limits.

## Project structure

```
app/Services/RotationPlanner.php    the planner: filters, 4 criteria, top 3, drivers, confidence (pure PHP)
app/Services/PlanPresenter.php      planner result → JSON with fr / ar / ary sentences
app/Services/NasaPowerService.php   NASA POWER client, DB-first storage, annual series, seasonProfile()
app/Services/SeasonIndicators.php   growing-season indicators from daily data (pure PHP)
app/Services/SoilGridsService.php   SoilGrids client, DB-first storage, nearby-farmland fallback
app/Services/SoilMath.php           d_factor conversion, 0–30 cm weighting, USDA texture, OM class (pure PHP)
app/Services/FieldLocator.php       snap a point to the POWER grid, Morocco bounds, nearest preset city
app/Services/TrendAnalyzer.php      Sen's slope, Mann–Kendall, anomalies (pure PHP)
app/Services/FarmIndicators.php     yearly hot days, dry days, longest dry spell (pure PHP)
app/Services/LandCheckService.php   land check: FAO classes, drought frequency, water, K factor, erosion, confidence (pure PHP)
app/Services/Evapotranspiration.php FAO-56 ET0 (Penman–Monteith, Hargreaves), Kc curve, effective rain (pure PHP)
app/Services/TerrainService.php     Open Topo Data client (NASA SRTM 30 m), 3×3 grid, Horn slope, DB-first storage
app/Services/FireHistoryService.php FIRMS detections per year within 2 / 10 km (bounding box + distance, no PostGIS)
app/Services/VegetationService.php  ORNL MODIS NDVI client (10 dates/request, resumable) + pure season analysis
app/Http/Controllers/               PlanController (/api/plan), FieldController (/api/field, /api/location),
                                    ClimateController (/api/trend, /api/trends/map), PageController,
                                    LandCheckController (/land-check, /api/land-check)
app/Console/Commands/               climate:sync, soil:sync, terrain:sync, fires:import, vegetation:sync
config/crops.php                    every agronomic number with its source; rules; scoring weights
config/land_check.php               land check class boundaries (FAO S1–N), each with a source or assumption tag
resources/views/  public/js/  public/css/   Blade + vanilla JS + Chart.js / Leaflet (CDN) + plain CSS
lang/{fr,ar,ary}/                   all user-facing text
tests/                              unit + feature tests; fixtures = saved real API responses
```

Stack: Laravel 13, Blade, vanilla JavaScript, [Chart.js 4.4.3](https://www.chartjs.org/) and
[Leaflet 1.9.4](https://leafletjs.com/) from CDN, OpenStreetMap tiles, SQLite in development and Supabase PostgreSQL
in production.

## Team

| Name | Role |
|---|---|
| _Name_ | _Role_ |
| _Name_ | _Role_ |
| _Name_ | _Role_ |

---

## Résumé en français

**TERRA SCOPE** est une application web trilingue (français, arabe, darija) réalisée pour le
**NASA Space Apps Challenge 2026 — Field Shift: Adapting Farms with NASA Data**. Elle aide les petits agriculteurs
marocains, surtout en pluvial, à choisir une **rotation de cultures pour les 3 prochaines saisons**, adaptée à leur
sol et à un climat de plus en plus chaud et sec.

- **Parcelle** : une des 22 villes, ou un point touché sur la carte (les données NASA POWER sont téléchargées
  pour cette maille d'environ 50 km).
- **Sol** : texture, pH et matière organique pré-remplis depuis ISRIC SoilGrids (250 m), **modifiables** par
  l'agriculteur, avec la source de chaque valeur.
- **Résultats** : 3 rotations notées sur 4 critères (santé du sol, eau, climat qui change, mauvaises années),
  expliquées en phrases simples, avec un niveau de confiance, et toutes les rotations écartées avec leur raison.
  Le plan s'imprime et se partage par lien (WhatsApp).
- **Honnêteté** : aide à la décision fondée sur des règles, pas un modèle de rendement ni un conseil professionnel.
  Chaque valeur agronomique cite sa source ; les hypothèses sont listées ci-dessus.

Installation : voir [Run it locally](#run-it-locally). Avant la démo : `php artisan climate:sync` puis
`php artisan soil:sync`.
# Hakathon-Nasa2026 echo Hakathon-Nasa2026
