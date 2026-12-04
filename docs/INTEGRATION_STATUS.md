# TERRA SCOPE — Integration Status (2026-11-15, premium entrepreneur experience)

React (TanStack Start) is the interface; Laravel is the agricultural intelligence behind a stateless REST API (`/api/v1`). The two repositories stay separate.

## Start the platform locally (Windows)

Open **two new terminals**: Node, Bun and Composer were installed today, and only new terminals see them.

**1. API (Laravel), port 8010**
```bash
cd C:\Users\HP\Desktop\TERRA-SCOPE-INTEGRATION\terra-scope-backend
php artisan serve --host=127.0.0.1 --port=8010
```

**2. Interface (React), port 8080**
```bash
cd C:\Users\HP\Desktop\TERRA-SCOPE-INTEGRATION\project-migration-hub-main
bun run dev
```

Open **http://localhost:8080**. Health check: http://127.0.0.1:8010/up

- **Port 8010, not 8000:** another Laravel app on this machine (`Documents\NASA MOROCCO\nasa-morocco-app`) already listens on 127.0.0.1:8000. The frontend reads the API address from `project-migration-hub-main/.env.local` (`VITE_API_URL=http://127.0.0.1:8010`, git-ignored).
- **Branches:** both repositories' `main` branches hold all the work, including the premium entrepreneur experience.
- **CORS:** the API accepts `http://localhost:8080` by default (`CORS_ALLOWED_ORIGINS`, see `.env.example`).
- **Requests are served one at a time:** `php artisan serve` is single-threaded, so a page's first requests queue for a second or two. That's fine for a demo. Production needs PHP-FPM.
- **Data already in the local database:**
  - NASA climate: all 22 cities.
  - Terrain (SRTM): all 22 cities.
  - SoilGrids soil: 16 of 22 cities.
  - MODIS vegetation: Meknès only.
  - FIRMS fires: none.

## Platform map

| Page | URL | Role |
|---|---|---|
| Home | `/` | Brand, primary action "Planifier ma rotation", secondary "Explore" |
| Crop Rotation Planner | `/planifier` | **Main tool**: 3 rotations for a city or a field |
| Climate | `/climat` | Climate Detective + 22-city trend map |
| Explore | `/explore` | Morocco map; farmer (29-crop guide → planner) or entrepreneur (two investment paths, then illustrative projects). `?profil=&region=` reopens a region and profile |
| Land check | `/diagnostic` | Entrepreneur path 1, agricultural investment: screening of a piece of land before buying |
| Real-estate diagnostic | `/diagnostic-immobilier` | Entrepreneur path 2: environmental screening before a construction project (no score, never "safe" or "buildable") |
| About | `/a-propos` | About TERRA SCOPE |

## What works (verified today)

| Feature | How it was verified |
|---|---|
| API `/api/v1` | 14 contract tests: v1 JSON identical to the legacy `/api/*` in fr/ar/ary, stateless (no session, no CSRF), CORS, rate limits, land check labels identical to the Blade wording |
| Crop Rotation Planner | Browser: city, pin or GPS → soil → history and priorities → 3 rotations, scores, criteria, dry/normal/hot scenarios, explanations, confidence, climate shift, why-not, rejected rotations, sources, print/share. Parity: legacy = v1 byte for byte, same top 3 shown |
| Land Check | Browser: place → area → water plan → nine-section report (summary and FAO class, limiting factor, strengths, data confidence; soil and relief; climate; water and irrigation need; risks; vegetation, crop classes, rotations; limits; checks before buying; sources). Parity with the Blade report: 191/191 fragments (Meknès fr; Rabat ar without soil), apart from glyphs and the print-only brand line |
| Climate | Browser: trends, anomaly stripes, Sen's slope series, 5 metrics, farm indicators, method; 22-city trend map |
| Explore | Browser: 29 crops in 6 groups with 7 filters; farmer → planner (region's reference city, and in the dialog of the 9 crops the planner scores); entrepreneur → land check; project cards and "illustrative" labels unchanged |
| Farmer journey | Desktop fr: Home → Explore → Casablanca-Settat → Agriculteur → Planifier → 3 rotations (92/92/91) → Climat opens on Casablanca |
| Entrepreneur journey | Desktop fr: Home → Explore → Souss-Massa → Entrepreneur → Évaluer un terrain ici (Agadir) → report |
| All 22 cities | API sweep: location, plan, trend and land check all 200; missing data reported as not assessed |
| Missing data / API down | Missing soil, terrain, fire or vegetation → "not assessed". API stopped → localized offline message + retry; one retry restores the page (verified live) |
| Entrepreneur paths | Browser: Explore → region → Entrepreneur → two path cards on the region's reference city → land check or real-estate diagnostic; breadcrumbs back to the same region, profile and city; path switch keeps the city. Real-estate report on Meknès (full data) and Rabat (no soil, no NDVI): map with plot-size circle, sample point and NASA cell; flood always "Non évalué"; soil marked not geotechnical; observed / to investigate / not assessed; 8 checks; sources with measured/modeled/derived |
| Languages | fr; ar (RTL: planner results, land check desktop and mobile); ary (planner, offline message); zgh (Tifinagh interface, French server analyses with the notice, per D5) |
| Mobile (375 px) | Home, planner results, climate, land check (fr, ar), Explore entrepreneur (fr), real-estate diagnostic (fr, ar, ary, zgh): no element past the screen edge |

## Tests

| Suite | Result |
|---|---|
| Laravel (`php artisan test`) | **149 / 149** (145 + 4 site screening) |
| Frontend (`bun run test`) | **90 / 90** (76 + 14 site screening, report and paths) |
| TypeScript (`bun x tsc --noEmit`) | 0 errors |
| Production build (`bun run build`) | succeeds |
| ESLint | 334 formatting errors (original baseline 336, D8: no repository-wide Prettier). New files: 0 errors |

## Branches and commits (nothing pushed)

| Repository | Branch | State |
|---|---|---|
| terra-scope-backend | `main` | `c55a426`: API v1, land check labels, `/api/v1/site-screening` |
| project-migration-hub-main | `main` | `019fdcf`: integration, branding, Land Check, Explore 29 crops, polish, two investment paths, real-estate diagnostic |

Both `main` branches were fast-forwarded on 2026-11-15, the second time after the premium entrepreneur work (feature branches kept for reference).

Rollback points: backend `backup/pre-integration-2026-11-15`; frontend tag `original-lovable-export`.

## Known limitations (honest list)

1. **Hero video and poster** exist only on Lovable hosting. Locally, the static brand hero is shown instead.
2. **SoilGrids outage today (HTTP 503).** Rabat, Safi, Tanger, Taroudant, Tétouan and Zagora have no stored soil:
   - the planner asks for the soil texture;
   - the land check shows soil as "not assessed".
   Run `php artisan soil:sync` later; it fetches only the missing cities.
3. **Fire history** needs the NASA FIRMS archive (manual download, then `php artisan fires:import`). It is shown as "not assessed" everywhere.
4. **Vegetation (NDVI)** is synced only for Meknès. Other cities show "not assessed". `php artisan vegetation:sync --city=…` takes about 20 minutes per city.
5. **Amazigh:**
   - server analyses (planner, climate, land check) are in French, with the notice (D5);
   - the 11 newly shown crops use their French text in Amazigh;
   - new ary and zgh interface strings and the ar/ary crop texts need a native review.
6. **Legacy Blade routes** are unchanged (D7). Their rate limits share one counter per IP; the v1 API does not.
7. **`APP_DEBUG=true`** in the local `.env`. Production must use `APP_DEBUG=false`.
8. **Production hosting** has not been decided (D4). The API needs a multi-worker PHP server (FPM).
9. **Real-estate diagnostic: what stays "Non évalué".** Flood hazard, seismic hazard, geotechnics (bearing capacity, foundations), zoning, land title, utilities, road access, groundwater and soil contamination: TERRA SCOPE has no dataset for them, so the report lists them and the official checks instead. Rainfall is shown only as an observation, never as a flood verdict.
10. **New ar/ary texts** of the two investment paths and the real-estate report need a native review (administrative names: وكالة الحوض المائي, الوكالة الحضرية, الوكالة الوطنية للمحافظة العقارية). Amazigh uses the French text (D5).
11. **Single-threaded dev API.** The first visit to a page queues a few requests (1–2 s). A brand-new field pin takes 20–40 s (NASA download).
