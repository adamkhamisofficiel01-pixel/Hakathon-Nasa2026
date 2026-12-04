# TERRA SCOPE — Implementation Roadmap (dependency-aware)

**Rules for every phase:**
- One feature branch per repo per phase.
- Additive changes first.
- No algorithm edits.
- Old Blade routes and old `/api/*` routes are kept until Phase 12.
- Each phase ends with: backend 131+ tests green, frontend Vitest green, build green.

**Rollback baseline:** backend `backup/pre-integration-2026-11-15` (= `ac45773`); frontend tag `original-lovable-export` (= `d08c1c0`).

```
P1 assets ─┐
P2 hygiene ┼─► P5 FE API client ─► P6 locale/nav ─► P7 Planner ─► P8 Climate ─► P9 Trend map ─► P10 Explore bridges ─► P11 Land Check ─► P12 deploy ─► P13 retire Blade
P3 API v1 ─┤        ▲
P4 data ───┘────────┘
```
P1, P2, P3 and P4 are independent of each other and can run in any order.

---

### P1: Brand assets recovery
- **Objective:** remove the dependency on Lovable `/__l5e/` URLs.
- **Files:** `src/assets/*.asset.json` (5) or replacement static files; consumers `components/site/SiteNav.tsx`, `SiteFooter.tsx`, `Hero.tsx`, `ComingSoon.tsx`, `components/about/AboutView.tsx`; `routes/__root.tsx` (add the Noto Sans Tifinagh font).
- **Dependencies:** **you** export the originals from Lovable (decision D3); hosting for the 16.7 MB video.
- **Risks:** originals unavailable; the video exceeds the repo's 10 MB rule; Lovable sync overwriting the files.
- **Tests:** a vitest that no source file contains `/__l5e/`; manual check of the 3 pages in 4 languages.
- **Acceptance:** logo, emblem, poster and video render from localhost; zgh text renders in Noto Sans Tifinagh.
- **Rollback:** revert the branch (5 files + root).

### P2: Frontend hygiene (no behaviour change)
- **Objective:** a green `tsc` gate.
- **Files:** `src/lib/i18n/messages/{fr,ar,ary,zgh}.ts` (add the 4 missing `cropCategory` labels), optionally `.gitattributes`.
- **Dependencies:** none. Prettier reformatting = separate opt-in commit (decision D8).
- **Risks:** translation quality for the new labels (needs a native review for ary and zgh).
- **Tests:** `tsc --noEmit` 0 errors; Vitest 23/23.
- **Acceptance:** `tsc` clean; UI unchanged (the labels are not yet shown).
- **Rollback:** revert the commit.

### P3: Backend stateless API v1 (additive)
- **Objective:** `/api/v1/*` usable cross-origin.
- **Files:** NEW `routes/api.php`, `app/Http/Middleware/ApiLocale.php`, `app/Http/Controllers/Api/V1/MetaController.php`, `CityController.php`, `config/cors.php`, `tests/Feature/Api/V1/*`; EDIT `bootstrap/app.php` (register `api:` routes + the stricter throttle); possibly `PlanPresenter::cropList()` visibility.
- **Dependencies:** none.
- **Risks:** route name clashes with the web `api.*` names (use a `v1.` prefix); locale middleware order; CORS too open or too closed.
- **Tests:** status/shape tests for each v1 endpoint, `?lang=ar` returns Arabic, `POST v1/field` with no CSRF gives a non-419 response, CORS header for the allowed origin only, throttle 429, the existing 131 tests unchanged.
- **Acceptance:** all v1 endpoints answer; Blade and old `/api/*` behave exactly as before.
- **Rollback:** delete the new files and revert `bootstrap/app.php`. Nothing else depends on them.

### P4: Local data readiness (ops, no code)
- **Objective:** realistic local data for parity checks.
- **Files:** none (DB only). Commands: `climate:sync`, `soil:sync`, optionally `terrain:sync`, `vegetation:sync --city=…`.
- **Dependencies:** network; ~15 min.
- **Risks:** upstream rate limits / outages (the commands are resumable).
- **Tests:** `/api/trends/map` returns 22 cities with trends; `/api/location` returns soil.
- **Acceptance:** all presets have climate and soil.
- **Rollback:** `migrate:fresh --seed` (local only).

### P5: Frontend API foundation
- **Objective:** typed, tested client; no visible UI change.
- **Files:** NEW `src/lib/api/{client,types,schemas,errors,queries}.ts`, `src/lib/terrascope/mappings.ts`, `src/lib/location/LocationContext.tsx`, `.env.example`; optional `vite.config.ts` (dev proxy through `defineConfig({vite})`, per the AGENTS rules).
- **Dependencies:** P3 (contract), P4 (data for manual checks).
- **Risks:** queries running during SSR (gate with client-only `enabled`); strict TS options.
- **Tests:** client unit tests with mocked fetch (URL, `lang`, timeout, 422/429/502 mapping); zod parse of the backend fixtures; mapping tests (every region resolves, every mapped crop key ∈ `/v1/meta`).
- **Acceptance:** hooks return typed data against the local Laravel.
- **Rollback:** delete `src/lib/api`, `location`, `mappings`.

### P6: Locale bridge + navigation entries
- **Objective:** language flows to the API; agricultural tools visible in nav (farmer first).
- **Files:** `src/lib/api/client.ts` (lang param; zgh → fr), `components/site/SiteNav.tsx` (NAV_ITEMS), `SiteFooter.tsx`, `messages/*.ts` (nav keys), new routes as `ComingSoon` placeholders.
- **Dependencies:** P5.
- **Risks:** nav overflow on mobile in Arabic and Tifinagh; the order of items reflects the product priority.
- **Tests:** routing test for each new route; i18n key parity remains (TS); a visual check in RTL.
- **Acceptance:** nav shows the agricultural tools first; the language switch changes API text.
- **Rollback:** revert the nav file + the routes.

### P7: Crop Rotation Planner (core)
- **Objective:** React planner with parity to Blade.
- **Files:** NEW `src/routes/planner.tsx` (name: D7), `src/components/field/FieldPicker.tsx`, `src/components/planner/{SoilStep,HistoryStep,Priorities,RotationCard,WhyNot,Rejected,ClimateShift,Sources,PrintView}.tsx`; `styles.css` (data tokens `--fam-*` mapped from the Blade palette); `messages/*.ts` (UI chrome only).
- **Dependencies:** P5, P6 (P4 for testing).
- **Risks:** 20–90 s first pin; Leaflet SSR; parity drift; payload rendering (2,026 rejected rows → collapsed or virtualized).
- **Tests:** render tests from the recorded `/api/plan` fixture; URL ↔ state round trip; **parity**: the same inputs give the same top 3 as Blade for 3 cities; RTL snapshot; print CSS check.
- **Acceptance:** a farmer can go from city/pin to 3 explained rotations to print/share, in fr/ar/ary (zgh with French server text, labelled).
- **Rollback:** remove the route and components; Blade `/planner` is still live.

### P8: Climate Detective
- **Objective:** React climate page with Recharts.
- **Files:** NEW `src/routes/climat.tsx`, `src/components/climate/{TrendCards,AnomalyStripes,SeriesChart,IndicatorCards}.tsx`; `styles.css` (`--div-*`, `--wet-*` data scales).
- **Dependencies:** P5–P6.
- **Risks:** RTL chart axes; colour meaning preserved.
- **Tests:** transform tests from the `/api/trend` fixture (Sen's line from `slope_per_year` + `intercept`); a render test.
- **Acceptance:** same numbers and sentences as the Blade page for Agadir.
- **Rollback:** remove the route.

### P9: Climate Trend Map
- **Objective:** trend map (a separate component reusing the Leaflet loader pattern, **not** inside `ExploreMap` first).
- **Files:** NEW `src/components/climate/TrendMap.tsx`, a route or a section of P8.
- **Dependencies:** P8 (scales), P4 (data).
- **Risks:** null trends for unsynced cities.
- **Tests:** legend classes; nulls render as "no data".
- **Acceptance:** 22 cities coloured; click opens Climate or Planner.
- **Rollback:** remove the component.

### P10: Explore ↔ tools bridges
- **Objective:** connect the existing Explore experience to the real tools, without redesigning it.
- **Files:** `components/explore/{ExploreView,LocationSummary,ProfileSelector,FarmerExperience,EntrepreneurExperience}.tsx`, `ExploreMap.tsx` (optional point mode behind a prop), `lib/terrascope/mappings.ts`, `messages/*`, `content/*` (the 11 missing crop texts, decision D5).
- **Dependencies:** P7 (planner exists), P11 is optional for the entrepreneur link.
- **Risks:** breaking the map and list sync (existing tests must stay green); region ≠ climate cell wording.
- **Tests:** existing `terrascope-data.test.ts`; new tests for region → nearest city and for showing all 29 crops; a manual flow.
- **Acceptance:** Farmer → "Plan a rotation here" works; all 29 crops are visible; Entrepreneur → "Check this land" (after P11).
- **Rollback:** revert the explore component changes (the files are isolated).

### P11: Land Check
- **Objective:** React land check (secondary, entrepreneur/land section).
- **Files:** NEW `src/routes/diagnostic.tsx`, `src/components/landcheck/*`; backend: either port the `lc_*` texts to the frontend or add a `LandCheckPresenter` (decision D6). Also read the inner shapes in `LandCheckService` first.
- **Dependencies:** P5–P7 (field picker), P3.
- **Risks:** the largest payload; legal wording; a GET with side effects.
- **Tests:** a render test per section with fixtures (full, no terrain, no fire, no NDVI); parity with Blade.
- **Acceptance:** same class, limiting factor, checklist and warnings as Blade.
- **Rollback:** remove the route; Blade `/land-check` is still live.

### P12: Production deployment
- **Objective:** both apps live.
- **Files:** backend prod `.env` (not in Git), cron, optional Dockerfile/CI; frontend env.
- **Dependencies:** P1, P3, P7 minimum; decision D4.
- **Risks:** Postgres untested; host time limits; initial sync rate limits.
- **Tests:** the backend suite against Postgres; smoke test of each v1 endpoint in prod; one new-pin end-to-end run; `/up` monitor.
- **Acceptance:** a public URL with planner and climate working in 3+ languages.
- **Rollback:** keep the previous deploy; DNS back; the DB migration is forward-only (snapshot first).

### P13: Retire Blade (optional, last)
- **Objective:** a single UI; old URLs redirect.
- **Files:** `routes/web.php` (redirects), `resources/views/*`, `public/js/*`, `public/css/app.css` (removal only after approval).
- **Dependencies:** parity on P7, P8, P9, P11 confirmed by you.
- **Risks:** breaking shared WhatsApp links (`/planner?…&plan=1`).
- **Tests:** redirect tests that keep the query strings.
- **Acceptance:** every old URL lands on the React equivalent with the same state.
- **Rollback:** restore the routes and views from Git.

---

## Safest first phase
**P3 (backend API v1, additive)** or **P1 (assets)**, both zero-risk to existing behaviour.
- P3 needs no input from you and is fully testable.
- P1 is blocked on your Lovable export.

Recommended order: start **P3**; do **P1** as soon as the assets are available; keep **P2** as a small parallel cleanup.
