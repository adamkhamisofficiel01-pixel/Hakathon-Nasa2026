# TERRA SCOPE — Integration Architecture (proposal, not implemented)

**Approved principles (from you):** Laravel 13 is the agricultural intelligence backend; React 19 / TanStack Start is the main frontend; both stay separate internally; they communicate over a stateless REST API; the React design system is the visual identity.

**Added constraint:** preserve the agricultural services and the database-first design (pages never wait on NASA when data is stored).

---

## 1. Target topology

```
 Browser (React app, 4 languages)
   │  HTML/JS (SSR shell)                     │  JSON over HTTPS (CORS, no cookies)
   ▼                                          ▼
 Frontend host                               API host  (api.<domain>)
 TanStack Start → Nitro → Cloudflare Worker  Laravel 13 / PHP 8.4  (+ cron: schedule:run)
 (static pages + SSR shell, no API calls     routes/api.php → /api/v1/*  ──► existing controllers/services
  during SSR for agricultural data)                         │
                                                            ▼
                                             DB: SQLite (dev) / Supabase Postgres (prod)
                                             External (server-side only): NASA POWER, SoilGrids,
                                             Open Topo Data, ORNL MODIS; FIRMS = offline CSV
```
The browser never talks to NASA, SoilGrids or the database.

## 2. Repository structure: monorepo vs separate repos

| Criterion | Monorepo (`backend/` + `frontend/`) | Two repositories (as today) |
|---|---|---|
| Atomic API + client change in one PR | ✅ | ❌ (two PRs, needs coordination) |
| Shared contract types / fixtures | ✅ simple (one folder) | ⚠️ copy or publish |
| **Lovable sync** (the frontend repo is Lovable-connected, per AGENTS.md) | ❌ Likely breaks the sync: Lovable syncs the connected branch and its project template sits at the repo root (`.lovable/project.json`). Moving the app into `frontend/` is UNVERIFIED with Lovable and risky | ✅ unchanged |
| **Existing backend history** (`origin/main`, 4 commits) | ⚠️ needs a history-preserving merge (subtree) | ✅ unchanged |
| CI | one pipeline with path filters | two simple pipelines |
| Deploy targets (Worker vs PHP host) | independent anyway | independent |
| Risk to existing projects | **Medium** (moves both roots) | **Low** (nothing moves) |

**Recommendation: keep two repositories, side by side in `TERRA-SCOPE-INTEGRATION/`, for now (safest).** Both roots stay exactly where they are, Lovable keeps working, and backend history is untouched. Share the API contract through:
- `terra-scope-backend/docs/api/v1/*.json`: response fixtures captured from feature tests (source of truth);
- `project-migration-hub-main/src/lib/api/types.ts`: TypeScript types plus a test that validates those fixtures against zod schemas (copied fixtures, or a path read in a test).

Revisit a monorepo only if you decide to leave Lovable (decision D1).

Folder-level plan (new files only, no moves):
```
terra-scope-backend/
  routes/api.php                         NEW  /api/v1/*
  app/Http/Middleware/ApiLocale.php      NEW  ?lang= → app()->setLocale()
  app/Http/Controllers/Api/V1/           NEW  thin: Meta, Cities (+ reuse Field/Plan/Climate/LandCheck controllers)
  config/cors.php                        NEW  (published) allowed origins from env
  tests/Feature/Api/V1/*Test.php         NEW  contract tests
  docs/api/v1/*.json                     NEW  captured fixtures
project-migration-hub-main/
  src/lib/api/{client,types,schemas,queries,errors}.ts   NEW
  src/lib/location/LocationContext.tsx                   NEW  shared location state
  src/lib/terrascope/mappings.ts                         NEW  crop IDs, region aliases
  src/routes/{planner,climat,carte,diagnostic}.tsx       NEW  (names: decision D7)
  src/components/{field,planner,climate,landcheck}/      NEW
  .env.example                                           NEW  VITE_API_URL
```

## 3. API communication
- **Base URL:** `import.meta.env.VITE_API_URL` (`http://127.0.0.1:8000` in dev, `https://api.<domain>` in prod). The Lovable config injects `VITE_*` (vite.config comment). Optional dev proxy through `defineConfig({ vite: { server: { proxy } } })`.
- **Versioning:** `/api/v1/*` in a new `routes/api.php` (stateless `api` middleware group: no session, no CSRF). It **delegates to the existing controllers** where their output is already JSON. The old `/api/*` web routes stay unchanged for Blade until Blade is retired.
- **v1 surface** (✅ exists today as web route · 🆕 new):

| v1 endpoint | Backing | |
|---|---|---|
| `GET /api/v1/meta` | constants: textures, OM classes, bounds, grid step, weights default, locales, crop keys | 🆕 |
| `GET /api/v1/cities` | `City::where('is_preset', true)` → id, name, name_ar, region, lat, lon | 🆕 |
| `GET /api/v1/location?city_id` | `FieldController@location` | ✅ |
| `POST /api/v1/field` | `FieldController@field` | ✅ (no CSRF in the api group) |
| `GET /api/v1/plan` | `PlanController@plan` | ✅ |
| `GET /api/v1/trend?city_id` | `ClimateController@trend` | ✅ |
| `GET /api/v1/trends/map` | `ClimateController@map` | ✅ |
| `GET /api/v1/land-check` | `LandCheckController@api` | ✅ (tighter throttle for lat/lon) |

Keeping query-string names identical to today means **zero algorithm changes**, and the share URLs keep the same parameter names.

## 4. Environment configuration
| Var | Where | Dev | Prod |
|---|---|---|---|
| `VITE_API_URL` | frontend | `http://127.0.0.1:8000` | `https://api.<domain>` |
| `CORS_ALLOWED_ORIGINS` (read in `config/cors.php`) | backend | `http://localhost:5173,http://localhost:8080` (UNKNOWN: Lovable dev port, see note) | `https://<domain>` (+ Lovable preview origin if kept) |
| `APP_DEBUG` | backend | true | **false** |
| `APP_URL` | backend | `http://127.0.0.1:8000` | `https://api.<domain>` |
| `DB_*` | backend | sqlite | Supabase pgsql, `DB_SSLMODE=require`, session pooler |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | backend | file / file / sync | same (README) |

Note: Phase 0 ran the dev server with `--port 5180`. The Lovable config's default dev port wasn't checked; read it from the first `bun dev` output.

## 5. Shared location state (frontend)
A single `LocationContext` (React context + URL search params as the source of truth), shared by Explore, Planner, Climate and Land Check:
```ts
type AppLocation =
  | { kind: "region";   region: RegionName; province?: string }            // Explore selection (static)
  | { kind: "city";     cityId: number; name: string; lat: number; lon: number; isPreset: true }
  | { kind: "field";    cityId: number; lat: number; lon: number; isPreset: false; snappedFrom: {lat:number; lon:number} };
```
- Explore keeps its own `TerritorySelection`. A "Use this area" action converts region → nearest preset city (client-side haversine on `/api/v1/cities`), or a clicked point → `POST /api/v1/field`.
- The planner reads `?city=` like the Blade planner, so links interoperate.
- No persistence beyond the URL in v1 (optionally localStorage for the "last field" later).

## 6. Error handling
| Backend | Client mapping |
|---|---|
| 422 `{message, errors}` | Inline field errors (react-hook-form `setError`) |
| 419 | Should not happen on v1 (stateless); treat as a config bug |
| 429 | Toast (sonner): "Too many requests, retry in a minute" |
| 502 `{message}` (NASA / SoilGrids down) | Inline panel with retry; for fields, show `fallback.notice` when present |
| network / timeout | Retry button; never an infinite spinner |
| 500 | The generic error component (already in `__root.tsx`) |

One `ApiError` class (`status`, `message`, `fieldErrors`) in `src/lib/api/errors.ts`. Messages from the server are already localized, so show them as they are.

## 7. Loading states
- **Normal requests** (<2 s): skeleton (`ui/skeleton`) in the result area.
- **First pin on a new cell** (`POST field`, 20–90 s): a dedicated progress state with honest steps ("NASA climate record… soil…"), `AbortController` with a 100 s timeout, the button disabled, and "one-time download" wording (as in the Blade UI).
- React Query: `staleTime: Infinity` for meta and cities; 24 h for trends (matches the server cache); plans keyed by the full normalized query. `retry: 0` for `POST field`, `retry: 1` for GETs on 502 only.
- Respect `useReducedMotion` in all new transitions (existing pattern).

## 8. API response typing
- Hand-written TS types from the live captures (`API_INVENTORY.md`), plus **zod schemas** (zod 3 is already installed) parsed at the client boundary. This fits `exactOptionalPropertyTypes` and `noUncheckedIndexedAccess`.
- A contract test on each side: the backend feature tests write fixtures to `docs/api/v1/`, and a frontend vitest parses those fixtures with the zod schemas. Drift then fails CI.
- Reuse `lib/terrascope/types.ts` (`Provenance`, `DataNature`), currently unused, for the "source" chips.

## 9. CORS and CSRF strategy
- **CSRF:** v1 routes in the stateless `api` group carry no cookies and no session, so no CSRF token is needed. Risk is controlled by: no authentication, rate limits, the Morocco bounding box, and idempotent grid-cell creation (at most ~800 cells).
- **CORS:** publish `config/cors.php`: `paths: ['api/v1/*']`, `allowed_origins` from env (no `*` in prod), `allowed_methods: ['GET','POST','OPTIONS']`, `supports_credentials: false`. Today the default allows `*` (verified).
- **TanStack CSRF middleware** (`src/start.ts`) applies only to TanStack server functions; leave it untouched.
- **Throttles:** keep 10/min for `POST field`; apply 10/min to `land-check` with `lat/lon` (it creates rows).
- If auth is added later: Sanctum token mode (no cookies), so this strategy still holds.

## 10. Caching
| Layer | What | TTL |
|---|---|---|
| Laravel file cache (existing) | series, season profile, trends map | 24 h, cleared by sync |
| HTTP | `Cache-Control: public, max-age=3600` on meta, cities, trends/map (v1 only, optional) | 1 h |
| React Query | meta, cities ∞; trends 24 h; plans 1 h per query key | — |
| CDN (Cloudflare) | frontend static assets only; **don't cache** `POST field` / plan | — |

The database-first rule is unchanged: only `climate:sync` (monthly) refreshes NASA data.

## 11. Deployment architecture
| Component | Option (recommended first) | Requirements |
|---|---|---|
| Frontend | Lovable publish / Cloudflare Workers (existing build target) | `VITE_API_URL`; brand assets hosted outside Lovable pointers |
| Backend | PHP 8.4 host with cron and ≥ 90 s execution (VPS + Nginx/PHP-FPM, Forge, Railway, Render, Fly.io: **decision D4**) | `pdo_pgsql`, `intl`, writable `storage/`, `* * * * * php artisan schedule:run` |
| DB | Supabase Postgres (planned in the README) | **Postgres run of the test suite first** (only SQLite tested) |
| Data seeding | `migrate --seed`, `climate:sync`, `soil:sync`, `terrain:sync`, `fires:import`, `vegetation:sync` (demo cities) | before go-live |
| Monitoring | `/up` uptime check; Laravel log | — |
| Media | hero video (16.7 MB) + logos on object storage or CDN | Lovable assets exported first |

The frontend calls the API host **directly from the browser** rather than through the Worker, which avoids a Worker in the 90 s path.
