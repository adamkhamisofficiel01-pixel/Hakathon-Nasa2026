# TERRA SCOPE — Feature Integration Matrix

React components are listed under `project-migration-hub-main/src/`; Laravel endpoints are those verified in `API_INVENTORY.md`.
Complexity: **S** small (≤ 2 days) · **M** medium (3–5 days) · **L** large (1–2 weeks).
🔴 = **no matching backend endpoint**.

## Overview

| # | Feature | React today | Laravel today | Complexity | Priority |
|---|---|---|---|---|---|
| 1 | Homepage | `Hero`, `HomeAbout` | Blade `/` only | S | P1 |
| 2 | Interactive Moroccan map | `ExploreMap` | `/api/trends/map` (cities); 🔴 nothing region-level | M | P2 |
| 3 | FarmerExperience | `FarmerExperience` | 🔴 no crop encyclopaedia endpoint | S | P2 |
| 4 | Crop Rotation Planner | — (none) | `/api/location`, `POST /api/field`, `/api/plan` | **L** | **P1 (core)** |
| 5 | Climate Detective | — (none) | `/api/trend` | M | P1 |
| 6 | Climate Trend Map | — (none) | `/api/trends/map` | S–M | P2 |
| 7 | Land Check | — (none) | `/api/land-check` | **L** | P3 |
| 8 | EntrepreneurExperience | `EntrepreneurExperience` | 🔴 none | S | P3 |
| 9 | Reports | — (`export` strings only) | 🔴 none (Blade print CSS only) | M | P3 |
| 10 | Multilingual navigation | `SiteNav`, `LanguageSwitcher`, i18n | Session locale + `/lang/{locale}` | M | P1 (prerequisite) |

---

## 1. Homepage
| Aspect | Detail |
|---|---|
| React component | `routes/index.tsx` → `components/site/Hero.tsx`, `HomeAbout.tsx`, `SiteNav.tsx`, `SiteFooter.tsx` |
| Laravel endpoint | None needed (Blade `/` is replaced, not consumed) |
| Request data | — |
| Expected response | — |
| Complexity | S |
| Missing functionality | CTAs to the agricultural tools (planner and climate); the hero and logo media (404) |
| Risks | Media recovery from Lovable (blocker); changing the hero copy could dilute the brand. Keep layout and animation, change only copy and CTAs |

## 2. Interactive Moroccan map
| Aspect | Detail |
|---|---|
| React component | `components/explore/ExploreMap.tsx` (+ `ExploreView`, `LocationSummary`, `lib/terrascope/morocco.ts`) |
| Laravel endpoint | `GET /api/trends/map` (22 preset cities: lat, lon, region, trends). `POST /api/field` (point → grid cell) for a future point pick |
| Request data | `/api/trends/map`: none. `/api/field`: `{lat, lon}` inside the Morocco box |
| Expected response | `cities[] {id,name,region,lat,lon,period,temperature{…},precipitation{…}}`; field: `{city, soil, fallback}` |
| Complexity | M |
| Missing functionality | 🔴 **No region-level data** in the backend (the map is region/province based). The click handler discards lat/lon (only the polygon is selected). No city markers. There's no link between a region and the planner |
| Risks | `ExploreMap` (17 KB) keeps markers and state in sync, so adding layers can break it; put new layers behind props and add tests. Region naming: backend `Oriental` vs GeoJSON `L'Oriental`; `Dakhla-Oued Ed-Dahab` has no preset city. A region spans several climate cells, so the UI must not imply that a region equals one climate |

## 3. FarmerExperience
| Aspect | Detail |
|---|---|
| React component | `components/explore/FarmerExperience.tsx` (+ `lib/terrascope/crops.ts`, `content/*`) |
| Laravel endpoint | 🔴 **None for the encyclopaedia.** The planner's catalogue lives only inside `/api/plan` (`crops`, 14 keys) |
| Request data | — (static) |
| Expected response | — |
| Complexity | S |
| Missing functionality | Only cereal and vegetable groups are rendered (11 of 29 crops hidden); 11 crops lack ar/ary/zgh text; no "plan a rotation with this crop" action; no FE↔BE crop ID mapping |
| Crop ID mapping (verified both sides) | ble-dur↔durum_wheat · ble-tendre↔soft_wheat · orge↔barley · avoine↔oats · mais↔maize · pois-chiche↔chickpea · lentille↔lentil · feve↔faba_bean · luzerne↔alfalfa · petits-pois≈field_pea (*approximate*: green pea vs dry pea). Backend-only: vetch_oat, rapeseed, fallow, sugar_beet. Frontend-only: the 19 others |
| Risks | Two crop vocabularies with different scopes (region-level indicative vs field-level scored). They must stay visibly distinct: "Crop guide" vs "Rotation planner" |

## 4. Crop Rotation Planner (core product)
| Aspect | Detail |
|---|---|
| React component | **None.** New route plus components (field picker, soil, history, priorities, results) |
| Laravel endpoint | `GET /api/location?city_id` · `POST /api/field {lat,lon}` · `GET /api/plan?…` |
| Request data | Step 1: `city_id` or `{lat,lon}`. Step 2: `texture` (12 USDA keys), `ph` 3–11, `om` low/medium/high or `om_pct` 0–20, `soil_source`. Step 3: `last`/`before` (14 crop keys + `other`), `irrigated`, `w_soil`/`w_water`/`w_stability` 0–100 |
| Expected response | `{city, seasons, inputs, crops, rotations[3]{rank,sequence,score,criteria,scenarios,range,explanation,water,carryover,confidence}, why_not, rejected{count,items,reasons}, accepted_count, climate, caveat}` (live-verified, ~110 KB) |
| Complexity | **L** |
| Missing functionality | 🔴 No JSON list of preset cities (stop-gap: `/api/trends/map`); 🔴 no enumerations endpoint (textures, OM classes, bounds); `POST /api/field` needs CSRF (419 cross-origin); locale is session-only (`Accept-Language` ignored); the share-URL state and print layout must be rebuilt in React |
| Risks | 20–90 s first-pin requests (UX + host timeouts); 110 KB payload (fine, but lazy-render the 2,026 rejected rows); server sentences exist only in fr/ar/ary, so zgh shows French; must give **the same results as Blade** for the same inputs (parity test) |

## 5. Climate Detective
| Aspect | Detail |
|---|---|
| React component | **None** (recharts is installed but unused) |
| Laravel endpoint | `GET /api/trend?city_id` |
| Request data | `city_id` (a preset city or an existing field cell) |
| Expected response | `{city, period, baseline, temperature{series[45],anomalies[45],slope…,confidence,confidence_label,sentence}, precipitation{…}, indicators{hot_days,dry_days,max_dry_spell}|null, caveat, source, updated}` (live-verified) |
| Complexity | M |
| Missing functionality | Charts (anomaly stripes, series + Sen's slope line from `slope_per_year`/`intercept`), city selector (needs a cities list) |
| Risks | Keeping the meaning of the backend's diverging data scales (`--div-*`, `--wet-*` in Blade CSS) inside the React palette; RTL charts (axis direction) |

## 6. Climate Trend Map
| Aspect | Detail |
|---|---|
| React component | **None** (could be a layer of `ExploreMap` or a separate map component reusing its Leaflet loader) |
| Laravel endpoint | `GET /api/trends/map` (DB only, cached 24 h) |
| Request data | none (+ locale) |
| Expected response | `{cities[22]{…}, source}` |
| Complexity | S–M |
| Missing functionality | Legend and colour scale; click → Climate Detective / Planner for the city |
| Risks | **Local DB has data for 1 of 22 cities** (run `climate:sync` before testing); handle the nulls |

## 7. Land Check
| Aspect | Detail |
|---|---|
| React component | **None** |
| Laravel endpoint | `GET /api/land-check?city_id|lat&lon&ha&irrigated` |
| Request data | `city_id` or `lat`+`lon` (Morocco box), `ha` 0.1–1000, `irrigated` boolean |
| Expected response | `{location, query, report{mode,hectares,summary,soil,terrain,fire,vegetation,erosion,climate,water,crops,rotations,not_assessed,assumptions}, labels{class,limiting,confidence}, planner_url}` *(from code; inner shapes partly UNKNOWN, see API_INVENTORY §2.6)* |
| Complexity | **L** |
| Missing functionality | The report is mostly **codes**; the wording lives in Blade + `lang/*/ui.php` (`lc_*` keys). React needs those texts, either via a new presenter or by porting the keys. `planner_url` points to the Blade route |
| Risks | A GET that creates rows and calls external APIs, throttled only 120/min; the largest UI; the legal wording ("never says buy or don't buy", the mandatory groundwater warning) must be kept word for word |

## 8. EntrepreneurExperience
| Aspect | Detail |
|---|---|
| React component | `components/explore/EntrepreneurExperience.tsx` (+ `lib/terrascope/projects.ts`, markers in `ExploreMap`) |
| Laravel endpoint | 🔴 **None** (and none needed for the concepts) |
| Request data | — |
| Expected response | — |
| Complexity | S (link to Land Check only) |
| Missing functionality | A path from "I'm looking at land" to Land Check; real project data (out of scope) |
| Risks | The illustrative projects must keep the "non existant, non approuvé" label; keep the section secondary in navigation (product priority) |

## 9. Reports
| Aspect | Detail |
|---|---|
| React component | **None.** `messages.export` / `exportPage` strings exist without a route; `--map-pr-*` print tokens exist |
| Laravel endpoint | 🔴 **None.** Blade relies on browser print (`@media print` in `public/css/app.css`) + share URLs (`history.replaceState`, a WhatsApp link in `planner.js`) |
| Request data | — |
| Expected response | — |
| Complexity | M (print-first) / L (real export formats) |
| Missing functionality | Print layout for the React planner and land check; share/WhatsApp; PDF/CSV/GeoJSON export (roadmap #5) |
| Risks | Scope creep. Recommendation: reproduce **print + share URL** first, which equals today's backend capability, and defer file exports |

## 10. Multilingual navigation
| Aspect | Detail |
|---|---|
| React component | `lib/i18n/*`, `SiteNav.tsx`, `LanguageSwitcher.tsx` |
| Laravel endpoint | `GET /lang/{locale}` (session + redirect, Blade only). JSON endpoints read the session locale |
| Request data | Needed: a stateless locale per request (`?lang=` or `Accept-Language`), **not supported today** |
| Expected response | Localized strings in fr/ar/ary |
| Complexity | M (one backend middleware + FE client param + nav items in 4 languages) |
| Missing functionality | 🔴 Stateless locale on the backend; 🔴 **zgh** in the backend (no `lang/zgh`); nav entries for the new tools in the 4 message files |
| Risks | Mixed-language screens in zgh (French server sentences); French SSR flash before the localStorage language applies; SEO meta stays French |

---

## Features without a backend endpoint (consolidated)
1. Region-level map data (choropleth is frontend-static).
2. Crop encyclopaedia (FarmerExperience).
3. Entrepreneur project concepts.
4. Reports / exports (beyond browser print).
5. Preset city list as standalone JSON.
6. Enumerations / metadata.
7. Stateless locale and Amazigh server text.

## Backend capabilities without a frontend (consolidated)
Planner, Climate Detective, Trend Map, Land Check, field/point creation, soil prefill, terrain, fire history, NDVI, data provenance and confidence, assumptions list.
