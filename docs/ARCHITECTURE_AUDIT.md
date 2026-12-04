# TERRA SCOPE — Phase 0.5 Architecture Audit

**Date:** 2026-11-15 · **Mode:** read-only. No application source was modified, nothing was installed, and nothing was refactored.

**Repositories:**
- `terra-scope-backend` @ `ac45773` (backup branch `backup/pre-integration-2026-11-15`).
- `project-migration-hub-main` @ `d08c1c0` (tag `original-lovable-export`).

**Companion documents:**
| File | Content |
|---|---|
| `API_INVENTORY.md` | every endpoint, its parameters, live response shapes and errors |
| `FRONTEND_INVENTORY.md` | every route, component, data module and asset, with its status |
| `FEATURE_INTEGRATION_MATRIX.md` | the 10 features mapped across both projects |
| `INTEGRATION_ARCHITECTURE.md` | target design and the monorepo vs two-repo comparison |
| `IMPLEMENTATION_ROADMAP.md` | phases with files, risks, tests, acceptance criteria and rollback |

**Verification methods:**
- Reading the source.
- `artisan route:list`.
- **Live HTTP captures** from the local backend for GET endpoints whose data was already stored. No external calls were triggered; the local cache files written are git-ignored.
- A script that imports the real frontend i18n modules to measure coverage.
- Phase 0 test, type-check and build results.

Anything not verified is marked **UNKNOWN**.

---

## 1. Backend architecture (summary; details in API_INVENTORY.md)

**Layers:** `routes/web.php` → 5 controllers → 14 services → 5 Eloquent models + query builder → SQLite/Postgres. Artisan commands and a monthly scheduler fill the data ("database first").

**Controllers and responsibilities:**
| Controller | Responsibility |
|---|---|
| `PageController` | Blade pages + the language switch |
| `FieldController` | preset city / point → grid cell + data prefill |
| `PlanController` | validate inputs → `RotationPlanner` → `PlanPresenter` |
| `ClimateController` | trends + the trend map (cached) |
| `LandCheckController` | aggregates 7 services into `LandCheckService` (Blade page + JSON) |

**Agricultural algorithms** (pure PHP, unit-tested; all constants in `config/crops.php` / `config/land_check.php` with sources or an `'assumption'` tag):
| Area | Algorithm |
|---|---|
| Rotation | 14³ sequences, hard filters, 4 criteria, dry/normal/hot scenarios, weighted top 3 |
| Climate trends | Sen's slope, Mann–Kendall, anomalies vs 1991–2020 (confidence `strong` p<0.01, `evidence` p<0.05, `none`) |
| Season indicators | season rain, spring heat ≥ 32 °C, frost, CDD, GWETROOT, heavy rain |
| Soil | SoilGrids unit conversion, 0–30 cm weighting, USDA texture, OM class |
| Water | FAO-56 Penman–Monteith / Hargreaves, Kc, effective rain, irrigation m³ |
| Land check | FAO S1–N classes (law of the minimum), drought frequency, EPIC K factor, erosion indicator, Horn slope, NDVI seasonality, FIRMS counts |

**Models and relationships (verified):**
| Model | Relationships |
|---|---|
| `City` | `hasMany ClimateData`, `hasOne SoilProfile`; accessor `display_name` (locale-aware; "Point lat, lon" for fields) |
| `ClimateData` | `belongsTo City` |
| `ClimateIndicator` | `belongsTo City` (no inverse declared on City) |
| `SoilProfile` | `belongsTo City` |
| `TerrainProfile` | `belongsTo City` (no inverse declared) |
| `User` | unused scaffold |

`fire_detections` has **no model and no city FK**: it is queried spatially by bounding box + distance. `ndvi_observations` has a city FK but **no model** (query builder). Every child table has `cascadeOnDelete` on `city_id`.

**External integrations:** NASA POWER (monthly + daily, AG community, no key), ISRIC SoilGrids v2.0, Open Topo Data SRTM 30 m, ORNL MODIS MOD13Q1 (sync only), NASA FIRMS (offline CSV). All are called server-side through Laravel `Http` with explicit timeouts. Several force IPv4.

**Caching:** file cache, 24 h, keys `trends-map`, per-city series, `season-profile:{id}`; invalidated by `NasaPowerService::forget()` on sync. Cached values are numeric, and localization happens after the read.

**Validation:** Laravel validator in every controller (rules listed per endpoint in API_INVENTORY §2), plus the Morocco bounding-box check in `FieldLocator`.

**Tests:** 9 unit + 11 feature files, **131 tests, all passing** (Phase 0), using recorded API fixtures and no network.

**Verified integration blockers:**
- Every JSON route is in the `web` group.
- `POST /api/field` gives **419** without a CSRF token.
- Locale comes from the session only (`Accept-Language` is ignored).
- CORS defaults to `*`.
- Debug-mode error JSON leaks file paths and traces.
- There is no JSON list of cities and no metadata endpoint.

## 2. Frontend architecture (summary; details in FRONTEND_INVENTORY.md)

- **Routes:** `/`, `/explore`, `/a-propos`, plus the root shell with 404 and error pages.
- **Layout:** `SiteNav` + `SiteFooter` are rendered per route (no layout route).
- **Status of the main features:**

| Feature | Status | Note |
|---|---|---|
| Shell / nav / i18n / RTL | **Functional** | brand images aside |
| Home, About | **Partial** | brand media return 404 outside Lovable |
| `ExploreMap` | **Functional** | static data; a click selects a polygon and discards the clicked point |
| `FarmerExperience` | **Partial** | 11 of 29 crops hidden; 3 TS errors |
| `EntrepreneurExperience` | **Static / mock** | labelled illustrative |
| Charts, dashboards, reports/export, API data, point selection, region advisor | **Not implemented** | — |

- **Static data:** 29 crops, 15 projects, 12 regions, 75 provinces (GeoJSON).
- **Tests:** 23 (data + routing).

**Preserve / adapt / remove:**
| Decision | Items |
|---|---|
| Preserve as is | `LanguageSwitcher`, `LanguageMark`, `ExploreLink`, `TopoLines`, `ExplorePanel`, `controls.tsx`, `lib/i18n/*` architecture, `lib/terrascope/{regions,geo,morocco,text,mapStats}`, all `components/ui/*`, `styles.css` tokens, GeoJSON |
| Preserve + adapt | `SiteNav` (nav items), `SiteFooter` (links, real contact), `Hero` / `HomeAbout` (CTAs, copy), `AboutView` (data sources), `ExploreView` / `ExploreMap` (location bridge, optional layers), `LocationSummary`, `ProfileSelector` (farmer first), `FarmerExperience` (all categories, planner link), `EntrepreneurExperience` (Land Check link), `lib/terrascope/types.ts` (use for API provenance) |
| Eventually remove (only after integration, with approval) | `ComingSoon.tsx` if not reused; `profile-farmer.jpg` / `profile-investor.jpg` if still unused; unused shadcn primitives and deps (recharts must stay); `advisor/*` if decision D6 says drop |

## 3. Feature integration matrix

See `FEATURE_INTEGRATION_MATRIX.md`. Features with **no backend endpoint**:
- region-level map data;
- the crop encyclopaedia;
- entrepreneur projects;
- reports/exports;
- a cities list;
- metadata;
- stateless locale and Amazigh.

Backend features with **no frontend**: planner, climate detective, trend map, land check.

## 4. Integration architecture

See `INTEGRATION_ARCHITECTURE.md`. In short:
- **Two repositories side by side (recommended, safest)** rather than a monorepo, because of the Lovable sync and the existing backend history.
- An additive `/api/v1` stateless group that **delegates to the existing controllers**, with stateless `?lang=` locale, env-driven CORS and no CSRF on v1.
- React Query + zod-typed client.
- A shared `LocationContext` backed by URL params.
- The browser calls the API host directly (no Worker in the 90 s path).

## 5. Design and user experience

### 5.1 Visual authority = Project B (React). Audit of what exists
| Aspect | Current React identity (verified) |
|---|---|
| Colours | oklch forest/ivory/gold system: `--forest`, `--ivory`, `--gold`, `--paper`, primary green `0.57 0.1 145`, card `0.33 0.06 160`, accent `0.8 0.08 135`. **Dark** theme on Home and About (forest background, video veil); **white "paper"** theme on Explore (`bg-paper text-forest`). Map colour system with crop greens, a gold selection and 8 category hues; high-contrast and print variants defined but not wired |
| Typography | Manrope (sans, light 300 headlines with a medium accent word), JetBrains Mono (uppercase tracked eyebrows, `ts-eyebrow`), IBM Plex Sans Arabic for ar/ary, Noto Sans Tifinagh **referenced but not loaded** |
| Navigation | Fixed, transparent header with a scroll scrim, `tone` light/dark, animated hover pill, mobile sheet, compact language dropdown; 3 items |
| Animations | `motion`: rise-in (`opacity 0→1`, `y 18→0`, ease `[0.22,1,0.36,1]`, ~1 s), `AnimatePresence` panel swaps, the `ExploreLink` white circular reveal, nav entrance; CSS shimmer and reticle; **reduced motion respected everywhere** |
| Components | Cards (`ts-card`, `ts-card-lift`), tags (`ts-tag`), filter chips, search field, notices, dialogs (`ts-dialog`), shadcn primitives |
| Maps | Leaflet with OSM tiles tinted by CSS, boundary classes driven by tokens, numbered category markers, styled popups and tooltips, a legend |
| Responsive | Mobile-first Tailwind (`sm`, `lg` breakpoints); Explore becomes a 5/7 two-column grid with a sticky map at `lg`; `svh` units; 79 logical-direction utilities against 1 physical (good RTL hygiene) |

### 5.2 How to add the Laravel features without breaking that identity
1. **Use the Explore "paper" page pattern for all tool pages** (planner, climate, land check): white background, `SiteNav tone="light"`, mono eyebrow, light headline with a medium green accent, `ts-card` panels, the same `rise()` motion. No new palette.
2. **Map, don't import, the Blade palette.** Blade colours (terracotta, Majorelle, sand) are dropped. Only the **meaningful data scales** are carried over, as new tokens inside `styles.css`:
   - crop families `--fam-*` → re-tinted in oklch to sit beside the forest greens. The backend already sends `color: "fam-cereal"` etc.
   - temperature diverging `--div-*` and rainfall `--wet-*` scales, for charts and the trend map only.
3. **Reuse existing primitives:**
   - slider for priorities, radio-group for rainfed/irrigated, select for texture and crops;
   - tabs for planner steps, accordion for "why not" and rejected rotations;
   - progress for the long first download, skeleton for loading, sonner for errors;
   - `ui/chart` (recharts) for trends.
4. **One shared `FieldPicker`** built on the `ExploreMap` Leaflet pattern (dynamic import, CSS-class styling, `ts-marker`), so every map looks the same.
5. **Server sentences shown as they are**, inside existing typographic styles. No layout depends on the text length (Arabic runs longer).

### 5.3 Product priority (agriculture first, entrepreneur secondary)
| Area | Proposal (copy and order only, no redesign) |
|---|---|
| Nav order | Accueil · **Planifier ma rotation** · **Climat** · Explorer · À propos. Land Check sits under Explorer / Entrepreneur and in the footer (as in Blade, where it is "discreet") |
| Hero | Primary CTA → planner; secondary → Explore (keeps the `ExploreLink` reveal) |
| `ProfileSelector` | Farmer card first and visually primary; Entrepreneur stays visible |
| `FarmerExperience` | Crop guide + "Plan a rotation for this area" CTA |
| `EntrepreneurExperience` | Concepts + "Check a piece of land" CTA → Land Check |

## 6. Translations and assets

### 6.1 Languages
| Language | Frontend (React) | Backend (Laravel) |
|---|---|---|
| French `fr` | 288/288 message keys; source for crop and project text | 463 `ui.php` keys (reference) |
| Arabic `ar` | 288/288 keys · crops 18/29 · projects 15/15 · places 102/102 | 463/463 keys, 0 missing |
| Darija `ary` | 288/288 keys · crops 18/29 · projects 15/15 · places (shares the ar names) | 463/463 keys, 0 missing |
| Amazigh `zgh` | 288/288 keys · crops 18/29 · projects 15/15 · places 102/102 (Tifinagh) | **Not supported** (no `lang/zgh`, not in `config/nasa.php` `locales`) |

- The 11 crops missing from the ar/ary/zgh content packs: pois-chiche, lentille, feve, olivier, amandier, palmier-dattier, figuier-barbarie, agrumes, menthe, safran, luzerne. These are also the crops the UI hides.
- Message keys missing in the frontend: `cropCategory.{legume,fruit,aromatic,fodder}` in **all 4 languages** (the cause of the TS errors).
- Key parity: the frontend enforces it with the TS `Messages` type. The backend isn't enforced by a test, but it is complete today (verified by script).

### 6.2 RTL and Tifinagh
| Aspect | Status |
|---|---|
| Frontend RTL | `dir` and `lang` set on `<html>`, Radix `DirectionProvider`, logical utilities, RTL popup fixes, letter-spacing and italics disabled for Arabic and Tifinagh. ✅ |
| French flash | SSR always renders French; the stored language applies after hydration, so there's a flash for ar/ary/zgh users. Tolerable now; fix later (cookie or URL-based language) |
| Tifinagh | LTR, `data-script="tifinagh"`, `htmlLang zgh-Tfng`. ❌ The Noto Sans Tifinagh font is **not loaded** (the Google Fonts URL in `__root.tsx` only has IBM Plex Sans Arabic, JetBrains Mono, Manrope), so it falls back to whatever system font has Tifinagh glyphs. UNKNOWN: rendering on devices without such a font |
| Backend locale | Session-only (`SetLocale`); `/lang/{locale}` + Referer redirect; `ary` → `<html lang="ar-MA">`; RTL for ar/ary in Blade. **Ignores `Accept-Language`** (verified) |

### 6.3 Missing asset references (not replaced, per instructions)
| Asset pointer (`src/assets/`) | Used in | Result |
|---|---|---|
| `terrascope-logo.png.asset.json` | `components/site/SiteNav.tsx:6, :70`; `components/site/SiteFooter.tsx:4, :27` | 404 |
| `terrascope-logo-dark.png.asset.json` | `components/site/SiteNav.tsx:7, :70` | 404 |
| `terrascope-emblem.png.asset.json` | `components/about/AboutView.tsx:16, :130` | 404 |
| `terrascope-hero-poster.jpg.asset.json` | `components/site/Hero.tsx:16, :85, :95`; `components/about/AboutView.tsx:15, :53`; `components/site/ComingSoon.tsx:5, :16` | 404 |
| `terrascope-hero.mp4.asset.json` (16.7 MB) | `components/site/Hero.tsx:15, :98` | 404 (falls back to the poster, which also 404s) |
| Font: Noto Sans Tifinagh | `styles.css` (`.lang-glyph.is-tifinagh`, `[data-script="tifinagh"]` rules) | not loaded |

All pointers resolve to `/__l5e/assets-v1/<uuid>/<file>`, which exists only on Lovable hosting (verified 404 on the local dev server). The originals must come from the Lovable project.
Unused but present: `src/assets/profile-farmer.jpg`, `src/assets/profile-investor.jpg`.
Backend Blade fonts (Bricolage Grotesque, Cairo) and CDN libraries (Leaflet, Chart.js) are not needed by React.

---

## 7. Final summary

### Ready for integration
- All backend agricultural services, configs, migrations and commands. They are untouched and **131/131 tests are green**.
- Five JSON endpoints with stable, live-verified shapes: `location`, `plan`, `trend`, `trends/map`, `land-check`.
- The React shell, design tokens, i18n architecture (4 languages, RTL), the Leaflet SSR-safe pattern, shadcn primitives (including slider, select, tabs, chart), GeoJSON and geo helpers.
- Unused-but-ready pieces: `zod`, `react-hook-form`, `recharts`, React Query, `lib/terrascope/types.ts`.

### Needs attention
| # | Item | Severity |
|---|---|---|
| 1 | Brand media are Lovable-only pointers (404) | **blocker for visuals** |
| 2 | API is in the `web` group: CSRF 419 on `POST /api/field`, session-only locale, CORS `*` | **blocker for the API** |
| 3 | No cities, metadata or crop-catalogue endpoints | API gap |
| 4 | 3 TS errors + 11 hidden and untranslated crops in `FarmerExperience` | frontend bug |
| 5 | No Amazigh on the backend | i18n gap |
| 6 | Land Check JSON is code-based; its wording lives in Blade | port effort |
| 7 | `APP_DEBUG=true` leaks traces in error JSON | security (production) |
| 8 | Land check by lat/lon creates rows via GET at 120/min | abuse risk |
| 9 | Local DB has climate for 1 of 22 cities, soil for none | test data |
| 10 | Postgres path untested | deployment |
| 11 | Noto Sans Tifinagh not loaded | i18n quality |

### Decisions requiring your approval
| ID | Decision |
|---|---|
| D1 | Stay connected to Lovable? This determines the repo layout; recommended: keep two repos, decide on Lovable later |
| D2 | Confirm **two repositories side by side** (recommended) vs monorepo |
| D3 | Export the 5 brand assets from Lovable, and choose where to host the 16.7 MB video |
| D4 | Production host for Laravel (PHP 8.4, cron, ≥ 90 s) and the frontend target (Lovable/Cloudflare or other) |
| D5 | Amazigh strategy for server-generated text (French fallback now vs translating `lang/zgh`), plus who reviews ary/zgh translations |
| D6 | (a) Land Check wording: port `lc_*` keys to React, or add a backend presenter; (b) the region advisor (`advisor/*`): keep dormant or drop |
| D7 | URL names for the new pages (`/planner`, `/climat`, `/carte`, `/diagnostic`, or French/English variants) |
| D8 | Allow a one-time Prettier formatting commit on the frontend (336 lint errors) |
| D9 | Navigation order and wording that put the farmer tools first (§5.3) |

### Safest first implementation phase
**P3: Backend stateless API v1 (additive).**
- New files only: `routes/api.php`, `ApiLocale` middleware, `config/cors.php`, 2 small controllers, contract tests, plus one registration line in `bootstrap/app.php`.
- Existing routes, Blade pages and algorithms stay untouched.
- The whole phase can be undone by deleting those files.
- It needs no decisions from you and unblocks all frontend work.

**P1 (assets)** is equally low-risk but waits on D3.

**Phase 0.5 is complete. No implementation has started. Waiting for explicit approval.**
