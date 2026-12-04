# TERRA SCOPE — Phase 0 Report (environment & baselines)

**Date:** 2026-11-15 · **Scope:** Phase 0 only. No integration work, no source changes, no dependency version changes, no deletions.

## Summary

| Area | Result |
|---|---|
| Project safety | ✅ Laravel backup branch created · ✅ Frontend put under Git and the original committed and tagged |
| Toolchain | ✅ PHP 8.4.27 (all extensions) · ✅ Git 2.53 · ✅ Composer 2.11.2 · ✅ Node 26.13.1 / npm 11.20.0 · ✅ Bun 1.4.4 (Composer, Node and Bun were installed this phase) |
| Backend tests | ✅ **131 / 131 passed**, 3,934 assertions, 0 failed (44.6 s) |
| Backend app start | ✅ Boots; all 5 pages, 5 GET APIs and `/up` return 200 |
| Frontend tests (Vitest) | ✅ **23 / 23 passed** in 2 files (7.2 s) |
| Frontend TypeScript | ❌ **3 errors** (one root cause, existing code) |
| Frontend lint | ❌ 336 errors (all Prettier formatting) + 13 warnings (existing code) |
| Frontend production build | ✅ Succeeds (2.5 s, Nitro → Cloudflare Worker output) |
| Frontend app start | ✅ `/`, `/explore`, `/a-propos` return 200 · ❌ logo, emblem, poster and hero video return **404** (Lovable assets) |

Both working trees are clean after the phase. Everything created (`vendor/`, `node_modules/`, `.env`, `database.sqlite`, `.output/`, `.wrangler/`) is git-ignored.

---

## 1. Project safety

| Project | Before | Action | After |
|---|---|---|---|
| `terra-scope-backend` | Git repo on `main`, up to date with `origin/main`, clean, 4 commits (HEAD `ac45773`) | Created local branch **`backup/pre-integration-2026-11-15`** at `ac45773` (not pushed) | Clean, still on `main` |
| `project-migration-hub-main` | **Not a Git repo** (Lovable export) | `git init -b main`, committed all 135 files unchanged as **`d08c1c0` "Baseline: frontend as received (Lovable export, unmodified)"**, tagged **`original-lovable-export`** | Clean |

Notes:
- The global Git identity used for the frontend commit is `user.name = Projet` (global config). Change it with `git commit --amend --reset-author` before pushing if another author is wanted.
- `core.autocrlf=true` is set globally. Git stores the files with LF and may check them out with CRLF later. Add a `.gitattributes` (`* text=auto eol=lf`) in a future phase so Prettier and Lovable don't see whole-file diffs.
- No remote is configured for the frontend. If the Lovable project is linked to a GitHub repo, connect that remote before pushing, and **don't force-push** (Lovable's rule).

## 2. Environment

| Tool | Status | Version | Location / note |
|---|---|---|---|
| PHP | ✅ present | 8.4.27 ZTS x64 | winget `PHP.PHP.8.4`; `php.ini` loaded; `curl.cainfo` / `openssl.cafile` point to the bundled `cacert.pem` (no cURL error 60) |
| Required PHP extensions | ✅ all present | — | `pdo_sqlite`, `sqlite3`, `pdo_pgsql`, `pgsql`, `curl`, `mbstring`, `openssl`, `fileinfo`, `intl`, `bcmath`, `ctype`, `dom`, `tokenizer`, `xml`, `zip` |
| `max_execution_time` (CLI) | ℹ️ 0 | — | The web PHP for production must allow ≥ 90 s (README) |
| Git | ✅ present | 2.53.0.windows.3 | |
| Composer | ⬆️ **installed** | 2.11.2 | No official winget package exists. Downloaded `composer.phar` from getcomposer.org and **verified its SHA-256** against the site's checksum. Installed to `C:\Users\HP\bin\composer.phar` with `composer` (bash) and `composer.bat` wrappers |
| Node.js / npm | ⬆️ **installed** | 26.13.1 LTS / 11.20.0 | winget `OpenJS.NodeJS.LTS` → `C:\Program Files\nodejs` |
| Bun | ⬆️ **installed** | 1.4.4 | winget `Oven-sh.Bun`; aliases `bun` / `bunx` |
| SQLite CLI | ✅ present | 3.46.1 | optional |

⚠️ **Open a new terminal** for Node and Bun to be on PATH (winget changed PATH; shells already open don't see it).

## 3. Backend baseline (`terra-scope-backend`)

- `composer validate`: ✅ valid.
- `composer install` (from the lock file, no update): ✅ installed. Laravel resolved to **v13.40.0** (constraint `^13.17`), PHPUnit 12.5.43.
- `composer audit`: ✅ **no security advisories**.
- Local environment:
  - `.env` copied from `.env.example`.
  - `APP_KEY` generated.
  - `php artisan migrate --seed` created `database/database.sqlite`: all 14 migrations ran, and `CitySeeder` added 22 cities.
- **Tests:** `php artisan test` → **131 passed, 0 failed, 0 skipped, 3,934 assertions, 44.6 s.** The tests use in-memory SQLite and recorded fixtures; no network.
- **Start-up check** (`php artisan serve` on 127.0.0.1:8010, then stopped):

| Route | Status | Time |
|---|---|---|
| `/up` | 200 | 1.2 s |
| `/`, `/planner`, `/climate-detective`, `/map`, `/land-check` | 200 | ~1 s each |
| `/api/trends/map` | 200 | 1.2 s (cities listed, no trend data yet) |
| `/api/location?city_id=1` (Agadir) | 200 | **6.8 s**: an on-demand NASA POWER download (confirms outbound HTTPS to NASA works) |
| `/api/plan?city_id=1` | 200 | 1.4 s |

- Local DB after the check: `cities` 22, `climate_data` 4,905 rows and `climate_indicators` 406 rows (Agadir only, from the on-demand fetch), `soil_profiles` 0.
- `php artisan about`: Laravel 13.40.0, PHP 8.4.27, env `local`, **debug ENABLED**, locale `fr`, timezone UTC.
- `route:list`: 15 routes, the 12 documented ones plus framework `storage/{path}` (GET + signed PUT, local-disk serving) and `/up`.

## 4. Frontend baseline (`project-migration-hub-main`)

- `package.json` + `bun.lock` (lockfileVersion 1) inspected. Package manager: **Bun**, as the project specifies (`bunfig.toml`, 24 h release-age guard).
- `bun install --frozen-lockfile`: ✅ **522 packages**, 331 s. **The lock file is unchanged** (versions are exactly those locked, e.g. react 19.2.8, tailwindcss 4.3.3, motion 14.14.0, leaflet 1.9.4).
- **Vitest** (`bun run test`): ✅ **2 files, 23 tests passed** (`app-routing.test.tsx`, `terrascope-data.test.ts`).
- **TypeScript** (`bun x tsc --noEmit`): ❌ **3 errors, one root cause**:
  - `src/components/explore/FarmerExperience.tsx` lines 21, 111, 144: `t.cropCategory[c.category]` (TS7053).
  - The type `CropCategory` has 6 values (cereal, vegetable, legume, fruit, aromatic, fodder), but the messages object `cropCategory` only defines `cereal` and `vegetable`.
  - No runtime failure today (the data only contains cereals and vegetables), but the code does not type-check under `strict`.
- **ESLint** (`bun run lint`): ❌ 349 problems in existing code, none of them logic errors:
  - 336 × `prettier/prettier`: lines longer than the configured `printWidth: 100`. All auto-fixable.
  - 11 × `react-refresh/only-export-components` (warnings).
  - 2 × `react-hooks/exhaustive-deps` in `ExploreMap.tsx:193` and `:277`: ref values read in effect cleanup (warnings, worth a look later).
- **Production build** (`bun run build`): ✅ **succeeds** in 2.5 s. Output: `.output/` (server bundle for a Cloudflare Worker, `wrangler.json`, `_headers`) and `.wrangler/deploy/config.json`. One harmless warning: `inlineDynamicImports option is ignored because codeSplitting is specified`.
  - Largest server chunks: `@tanstack/react-router` 749 kB, `framer-motion` 455 kB, `leaflet` 242 kB, i18n 140 kB.
- **Dev server check** (`vite dev` on :5180, then stopped):
  - `/`, `/explore`, `/a-propos` return 200 (SSR HTML).
  - `/data/morocco-regions.geojson` returns 200.
  - An unknown path gives the 404 page (correct).
  - `/__l5e/assets-v1/.../terrascope-logo.png` and `.../terrascope-hero.mp4` return **404**. The logo, dark logo, emblem, hero poster and hero video **don't render outside Lovable hosting.**
  - Vite notice: `vite-tsconfig-paths` is redundant with Vite 8's native `resolve.tsconfigPaths`. This is informational; the Lovable config controls it.

## 5. Existing errors (found, not fixed)

| # | Project | Issue | Severity |
|---|---|---|---|
| E1 | Frontend | 3 TypeScript errors: `messages.cropCategory` is missing 4 of the 6 `CropCategory` keys (`FarmerExperience.tsx`) | Medium: blocks a strict `tsc` gate in CI |
| E2 | Frontend | Brand assets 404 locally (Lovable `/__l5e/` pointers; binaries not in the repo) | **High** for the integration (Phase 1) |
| E3 | Frontend | 336 Prettier formatting errors | Low (cosmetic, auto-fixable) |
| E4 | Frontend | 2 `exhaustive-deps` warnings on ref cleanup in `ExploreMap.tsx` | Low |
| E5 | Backend | None. All tests pass, no advisories | — |

## 6. Configuration problems

1. **`APP_DEBUG=true`** in `.env.example`, so in the local `.env` too. Fine locally; must be `false` in production.
2. **No climate or soil data synced yet**: only Agadir has climate data (on-demand), and no city has soil. Run `climate:sync` and `soil:sync` before a realistic demo.
3. Node and Bun aren't on PATH in terminals opened before this phase. Restart your terminal or VS Code.
4. The frontend has no Git remote. If the Lovable GitHub repo exists, its history may differ from this local baseline, so check that before pushing.
5. Line endings: global `core.autocrlf=true` with no `.gitattributes` in the frontend (risk of noisy diffs).
6. The Postgres/Supabase path is still unverified (tests run on SQLite only). `pdo_pgsql` is present, so this can be tested in a later phase.
7. `max_execution_time` for the web PHP in production must be ≥ 90 s for `POST /api/field`.

## 7. Next recommended actions (awaiting approval)

1. **Before Phase 1:**
   - Open a new terminal and confirm `node -v`, `bun -v`, `composer -V`.
   - Optionally run `php artisan climate:sync` (~2 min) and `php artisan soil:sync` (5–10 min) so the local Blade app has realistic data for later comparisons.
2. **Phase 1 (assets):** export the logo, dark logo, emblem, hero poster and hero video from Lovable. This is the only blocker for the frontend to render correctly outside Lovable.
3. **Small hygiene items** (each with your approval; each is a separate commit):
   - Fix E1, the missing `cropCategory` labels, so `tsc` is green.
   - Add `.gitattributes` for LF.
   - Optionally run `prettier --write` as one formatting-only commit.
4. Decide the open questions from the audit: keep Lovable, monorepo vs two repos, hosting, zgh strategy, the advisor module and the URL language.

**Phase 0 is complete. Nothing from Phase 1 or Phase 2 has been started. Waiting for your approval.**
