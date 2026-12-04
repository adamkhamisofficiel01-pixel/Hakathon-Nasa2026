# TERRA SCOPE — Frontend Inventory (React / TanStack Start)

**Source:** `project-migration-hub-main/` at commit `d08c1c0` (tag `original-lovable-export`) · verified 2026-11-15.

**How this was verified:**
- Every file under `src/` was read or grepped.
- Phase 0 results: Vitest 23/23 ✅, `tsc` 3 errors ❌, build ✅, dev server ✅.
- Translation coverage measured with a script that imports the real modules.

Status legend: **FUNCTIONAL** = works end to end · **PARTIAL** = works but incomplete or broken somewhere · **STATIC** = works on hard-coded or mock data · **NOT IMPLEMENTED** = only strings, types or tokens exist.

---

## 1. Stack (verified in `package.json` / lock)
React 19.2.8 · TanStack Start 1.168.60 / Router 1.170.41 (file-based, SSR) · React Query 5 (provider only, **no queries**) · Vite 8.1.5 via `@lovable.dev/vite-tanstack-config` (Nitro → Cloudflare Worker) · Tailwind 4.3.3 · shadcn/Radix (new-york) · `motion` 14.14 · Leaflet 1.9.4 (npm) · lucide-react · zod + react-hook-form (installed, unused) · recharts 2.15 (installed, **unused**). Package manager: Bun.

## 2. Routes

| File | URL | Renders | Status |
|---|---|---|---|
| `src/routes/__root.tsx` | shell | `<html lang="fr">`, head meta, Google Fonts (Manrope, JetBrains Mono, IBM Plex Sans Arabic), `I18nProvider`, `QueryClientProvider`, `<Outlet/>`, 404 and error components | FUNCTIONAL |
| `src/routes/index.tsx` | `/` | `SiteNav`, `Hero`, `HomeAbout`, `SiteFooter` | PARTIAL (brand media 404 outside Lovable) |
| `src/routes/explore.tsx` | `/explore` | `ExploreView` | STATIC |
| `src/routes/a-propos.tsx` | `/a-propos` | `AboutView` | PARTIAL (poster and emblem 404) |
| `src/routeTree.gen.ts` | — | generated; do not edit | — |

Server and runtime: `src/server.ts` (SSR error wrapper), `src/start.ts` (error middleware + TanStack CSRF middleware for server functions; **no server functions exist**), `src/router.tsx` (one QueryClient per request), `src/lib/error-capture.ts`, `error-page.ts`, `lovable-error-reporting.ts`.

## 3. Components

### 3.1 Layout and navigation (`src/components/site/`)
| Component | Role | Status | Decision |
|---|---|---|---|
| `SiteNav.tsx` | Fixed header: logo (light/dark), 3 items `/`, `/explore`, `/a-propos`, animated hover pill, scroll scrim, mobile sheet, `LanguageSwitcher`; `tone="dark|light"` | PARTIAL (logo 404) | **Preserve**; adapt by adding agricultural nav items |
| `SiteFooter.tsx` | Logo, social links, site links, contact | PARTIAL (logo 404; placeholder contact and socials from `lib/terrascope/site.ts`) | Preserve; adapt the links and content |
| `LanguageSwitcher.tsx` | Radix dropdown, 4 languages, `LanguageMark` glyphs | FUNCTIONAL | Preserve |
| `LanguageMark.tsx` | Language glyphs + `BrowserGlyph` | FUNCTIONAL | Preserve |
| `ExploreLink.tsx` | Link to `/explore` with a white circular reveal animation | FUNCTIONAL | Preserve (generalize later if new pages want the effect) |
| `TopoLines.tsx` | Decorative topographic SVG | FUNCTIONAL | Preserve |
| `ComingSoon.tsx` | Placeholder page | **Unused** (no importer) | Can be reused for not-yet-ported pages; otherwise remove later |

### 3.2 Homepage
| Component | Role | Status | Decision |
|---|---|---|---|
| `Hero.tsx` | Full-screen autoplay video with poster fallback (`onError` falls back to the image), veil and vignette, eyebrow, headline, CTA via `ExploreLink`, scroll cue to `#decouvrir` | PARTIAL (video and poster 404) | Preserve; adapt the CTA ("Plan my rotation" primary, Explore secondary) |
| `HomeAbout.tsx` | "Découvrir" section: sticky intro + cards, CTAs to Explore and About | FUNCTIONAL | Preserve; adapt the card content to the agricultural tools |

### 3.3 Explore (`src/components/explore/`)
| Component | Role | Status | Decision |
|---|---|---|---|
| `ExploreView.tsx` | Owns all state (`level`, `selection`, `profile`, `filter`, `activeProjectId`). Layout: intro, sticky map, panels. `AnimatePresence` transitions | STATIC | **Preserve**; adapt by adding a point-location state |
| `ExploreMap.tsx` (17 KB) | Leaflet imported dynamically in `useEffect` (SSR-safe). OSM tiles tinted by CSS. World → Morocco `flyToBounds`. Region/province GeoJSON layers with tooltips. **Click selects a polygon only; the clicked lat/lon is discarded** (only used to find the parent region of a province). Crop-presence choropleth toggle (regions only). Project markers with escaped popups. Reduced-motion aware | STATIC (FUNCTIONAL as a map) | **Preserve**; adapt with an optional point pick mode + preset-city/trend layer |
| `ExplorePanel.tsx` | Card wrapper | FUNCTIONAL | Preserve |
| `LocationSummary.tsx` | Selected territory summary, region shortcut list, reset | STATIC | Preserve; adapt with a "use this place in the planner" action |
| `ProfileSelector.tsx` | Farmer / Entrepreneur choice (motion buttons) | FUNCTIONAL | Preserve; reorder so the farmer is primary |
| `FarmerExperience.tsx` | Crop catalogue: search, filter chips, groups, detail dialog, "known in region" notice | **PARTIAL**: renders only `cereal` and `vegetable` groups and chips, so **11 of the 29 crops in the data are never shown** (legumes, fruit, aromatic, fodder). The type errors from Phase 0 come from this file (`t.cropCategory` has only 2 keys) | Preserve the UI; adapt to show all categories and link to the planner |
| `EntrepreneurExperience.tsx` | 15 illustrative project concepts: filter, search, cards, dialog, "show on map" | STATIC (clearly labelled "Concept illustratif — non existant, non approuvé") | Preserve as the **secondary** section; adapt by linking to Land Check |
| `controls.tsx` | `FilterChips`, `SearchField`, `Notice`, `EmptyResults` | FUNCTIONAL | Preserve (reuse in new pages) |
| `icons.ts` | lucide icon maps | FUNCTIONAL | Preserve |

### 3.4 About
| Component | Role | Status | Decision |
|---|---|---|---|
| `about/AboutView.tsx` | Vision, mission, goals cards, emblem, CTA to Explore | PARTIAL (poster and emblem 404) | Preserve; adapt by adding the data sources and limitations section |

### 3.5 UI primitives (`src/components/ui/`, shadcn)
46 files. **Imported by app code:** `button` (5×) and `dialog` (2×). `LanguageSwitcher` uses `@radix-ui/react-dropdown-menu` directly. All others are unused today: accordion, alert, alert-dialog, aspect-ratio, avatar, badge, breadcrumb, calendar, card, carousel, chart (recharts wrapper), checkbox, collapsible, command, context-menu, drawer, dropdown-menu, form, hover-card, input, input-otp, label, menubar, navigation-menu, pagination, popover, progress, radio-group, resizable, scroll-area, select, separator, sheet, sidebar, skeleton, slider, sonner, switch, table, tabs, textarea, toggle, toggle-group, tooltip.
**Decision:** preserve them all; several are exactly what the planner needs (slider, select, radio-group, tabs, accordion, progress, skeleton, tooltip, sonner, chart). Remove only after the integration, if still unused.

### 3.6 Charts and dashboards
**NOT IMPLEMENTED.** No component imports `recharts` or `components/ui/chart`. The only data visual is the map choropleth plus its legend.

### 3.7 Hooks
`hooks/use-mobile.tsx` (`useIsMobile`): not referenced by app components (only potentially by `ui/sidebar`).

## 4. Static data (`src/lib/terrascope/`)
| Module | Content (verified counts) | Status | Decision |
|---|---|---|---|
| `regions.ts` | 12 regions (exact GeoJSON names, test-enforced), `Profile`, `TerritorySelection` | FUNCTIONAL | Preserve |
| `crops.ts` | **29 crops**: cereal 6, vegetable 12, legume 3, fruit 5, aromatic 2, fodder 1. French-slug IDs (`ble-tendre`, `pois-chiche`, …), indicative `knownRegions`; `filterCrops`, `isKnownInRegion` | STATIC | Preserve as an encyclopaedia; map to backend keys |
| `projects.ts` | **15 illustrative projects** with lat/lon (test: inside their region) | STATIC / mock | Preserve, labelled illustrative |
| `mapStats.ts` | Crop-count classes per region (counts all 29 crops) | STATIC | Preserve |
| `morocco.ts` | Cached GeoJSON loader, `locateAdmin`, `MOROCCO_BOUNDS` | FUNCTIONAL | Preserve |
| `geo.ts` | haversine, point-in-polygon, formatting | FUNCTIONAL | Preserve |
| `text.ts` | Accent-insensitive matching | FUNCTIONAL | Preserve |
| `types.ts` | `DataNature`, `Provenance`, `SelectedLocation`, `locKey`, `UNAVAILABLE` | **Unused** (no importers), but designed for API data with provenance | **Adapt**: a good base for API typing |
| `site.ts` | Placeholder email and social URLs | STATIC placeholder | Adapt (real content) |
| `advisor/agronomy.ts`, `advisor/climate.ts` | Region-level advisor model (water need, yields, costs, risks, climate zones) | **Unused / NOT IMPLEMENTED** (roadmap item 9) | **Decision needed**: overlaps with the backend planner; recommend keeping dormant, not wiring |

`public/data/`: `morocco-country.geojson` (80 KB), `morocco-regions.geojson` (160 KB, 12 features), `morocco-provinces.geojson` (369 KB, 75 features). Source geoBoundaries (ODbL); attribution in `BOUNDARY_SOURCE`.

## 5. Translation architecture
- `src/lib/i18n/languages.ts`: `fr` (default, ltr, latin), `ar` (rtl, arabic), `ary` (rtl, arabic, `htmlLang "ary"`), `zgh` (ltr, tifinagh, `htmlLang "zgh-Tfng"`). Numbers and dates use Latin digits.
- `index.tsx`: `I18nProvider`. The server renders French; after hydration the language is restored from `localStorage["terrascope.lang"]`. It sets `<html lang dir data-script>` and wraps the app in the Radix `DirectionProvider`. `useI18n()` exposes `t`, `crop()`, `project()`, `place()`, `date()`. `textsFor(lang)` works outside React.
- `messages/{fr,ar,ary,zgh}.ts`: typed against `fr` (`Messages`). **288 keys each, 0 missing** (script-verified). Includes `export` and `exportPage` blocks with no route behind them.
- `content/{ar,ary,zgh}.ts`: crop and project texts. **15/15 projects translated; only 18/29 crops**. The 11 missing in all three languages are pois-chiche, lentille, feve, olivier, amandier, palmier-dattier, figuier-barbarie, agrumes, menthe, safran, luzerne. They fall back to French, and they are the same 11 crops the UI hides.
- `places-ar.ts`, `places-zgh.ts`: **102/102** place names covered (12 regions + 75 provinces + project cities).

Details in `ARCHITECTURE_AUDIT.md` §6.

## 6. Design tokens (`src/styles.css`, 31 KB)
- `@theme inline` registers fonts (`--font-sans: Manrope`, `--font-mono: JetBrains Mono`), radii, and colour aliases (`forest`, `ivory`, `gold`, `paper`, shadcn set, `chart-1..5`, sidebar set, glow shadows).
- `:root` palette (oklch): `--forest 0.22 0.045 160`, `--ivory 0.97 0.012 115`, `--gold 0.78 0.13 82`, `--paper #fff`, `--primary 0.57 0.1 145`, `--card 0.33 0.06 160`, `--accent 0.8 0.08 135`; hero veil, vignette and fade gradients.
- Map system: `--map-*` (bg, land, neutral, crop-1..5, boundary, province, country, select gold, label, halo, graticule, 8 project-category hues) plus `--map-hc-*` (high contrast) and `--map-pr-*` (print). **hc and pr have no UI switch** (intended for the unbuilt export page).
- Utility classes: `ts-eyebrow`, `ts-card`, `ts-card-lift`, `ts-tag`, `ts-dialog`, `ts-boundary`, `ts-marker`, `ts-popup`, `ts-tooltip`, `ts-crop-N`, `nav-scrim-*`, `hero-video`, `lang-*`.
- Animations: keyframes `reticle-pulse`, `panel-shimmer`, `shimmer-sweep`, `scroll-dot`, `lang-menu-in/out`; `@media (prefers-reduced-motion: reduce)`; `tw-animate-css`.
- Script rules: `[data-script="arabic"]` and `[data-script="tifinagh"]` set the font family (IBM Plex Sans Arabic / Noto Sans Tifinagh), disable letter-spacing and italics, and fix popup direction for RTL.

## 7. Assets
| File | Used at | Status |
|---|---|---|
| `src/assets/terrascope-logo.png.asset.json` | `SiteNav.tsx:6,70` · `SiteFooter.tsx:4,27` | ❌ pointer → 404 locally |
| `src/assets/terrascope-logo-dark.png.asset.json` | `SiteNav.tsx:7,70` | ❌ 404 |
| `src/assets/terrascope-emblem.png.asset.json` | `AboutView.tsx:16,130` | ❌ 404 |
| `src/assets/terrascope-hero-poster.jpg.asset.json` | `Hero.tsx:16,85,95` · `AboutView.tsx:15,53` · `ComingSoon.tsx:5,16` | ❌ 404 |
| `src/assets/terrascope-hero.mp4.asset.json` (16.7 MB) | `Hero.tsx:15,98` | ❌ 404 (falls back to the poster, which is also 404) |
| `src/assets/profile-farmer.jpg` (207 KB) | — | present, **unused** |
| `src/assets/profile-investor.jpg` (147 KB) | — | present, **unused** |
| `public/favicon.ico`, `public/robots.txt`, `public/data/*.geojson` | root, `morocco.ts` | ✅ present |

## 8. Existing tests
| File | Tests | What it covers |
|---|---|---|
| `src/test/app-routing.test.tsx` | 1 | `/` matches a route (not the 404) |
| `src/test/terrascope-data.test.ts` | 22 | region names = GeoJSON; 6 cereals and 12 vegetables; crop filters; 15 projects; each marker inside its region; project filters and search |
| `src/test/setup.ts` | — | jest-dom, `scrollTo`, `matchMedia` stubs |

There are no component-render tests, no i18n parity test (parity is enforced only by the TS `Messages` type) and no network/API tests.

## 9. Feature classification summary
| Feature | Status |
|---|---|
| Site shell, nav, footer, 404/error, language switch, RTL | FUNCTIONAL (brand images aside) |
| Homepage hero + about section | PARTIAL (media 404) |
| About page | PARTIAL (media 404) |
| Interactive Morocco map (regions/provinces) | FUNCTIONAL on static data |
| Crop-presence choropleth | STATIC (indicative) |
| Farmer crop catalogue | PARTIAL (11 crops hidden; TS errors) |
| Entrepreneur project concepts | STATIC / mock (labelled) |
| Any backend/API data | NOT IMPLEMENTED |
| Charts / dashboards | NOT IMPLEMENTED |
| Export page (`/export`) | NOT IMPLEMENTED (strings only) |
| Map palette switch (hc/print) | NOT IMPLEMENTED (tokens only) |
| Region advisor | NOT IMPLEMENTED (dead code) |
| Point/field selection | NOT IMPLEMENTED |
