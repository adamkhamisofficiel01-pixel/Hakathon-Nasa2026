import type { City } from "@/lib/api/schemas";
import { haversine } from "./geo";
import { loadBoundaries } from "./morocco";

/**
 * Bridges between the Explore map (12 regions, GeoJSON names) and the Laravel API (22 preset cities,
 * `cities.region` from the 2015 administrative division). Only spelling differences are mapped here;
 * a region is never treated as one climate: the API works on a city or a field cell.
 */
const REGION_ALIASES: Record<string, string> = {
  "L'Oriental": "Oriental", // GeoJSON name → API name
};

/**
 * Explore crop catalogue ids → the rotation planner's crop keys (config/crops.php), exact matches only.
 * Green peas (petits-pois, a vegetable) are not the planner's dry field pea, so they are not mapped.
 */
export const PLANNER_CROPS: Readonly<Record<string, string>> = {
  "ble-dur": "durum_wheat",
  "ble-tendre": "soft_wheat",
  orge: "barley",
  avoine: "oats",
  mais: "maize",
  "pois-chiche": "chickpea",
  lentille: "lentil",
  feve: "faba_bean",
  luzerne: "alfalfa",
};

export function apiRegionName(region: string): string {
  return REGION_ALIASES[region] ?? region;
}

/** API region name → the Explore map's (GeoJSON) spelling. */
export function geoRegionName(region: string): string {
  return Object.keys(REGION_ALIASES).find((k) => REGION_ALIASES[k] === region) ?? region;
}

/** Preset cities of a region (API spelling), alphabetically. */
export function citiesInRegion(region: string, cities: City[]): City[] {
  const name = apiRegionName(region);
  return cities.filter((c) => c.region === name).sort((a, b) => a.name.localeCompare(b.name));
}

export function nearestCity(lat: number, lon: number, cities: City[]): City | null {
  let best: City | null = null;
  let bestD = Infinity;
  for (const c of cities) {
    const d = haversine(lat, lon, c.lat, c.lon);
    if (d < bestD) {
      bestD = d;
      best = c;
    }
  }
  return best;
}

type Ring = [number, number][];

/** Centre of a region's bounding box (from the Explore GeoJSON), for regions with no preset city. */
export async function regionCenter(region: string): Promise<{ lat: number; lon: number } | null> {
  const regions = await loadBoundaries("regions");
  const feature = regions.features.find((f) => f.properties.name === region);
  if (!feature) return null;
  const polys =
    feature.geometry.type === "Polygon"
      ? [feature.geometry.coordinates]
      : feature.geometry.coordinates;
  let minLat = Infinity;
  let maxLat = -Infinity;
  let minLon = Infinity;
  let maxLon = -Infinity;
  for (const poly of polys)
    for (const ring of poly as Ring[])
      for (const [lon, lat] of ring) {
        minLat = Math.min(minLat, lat);
        maxLat = Math.max(maxLat, lat);
        minLon = Math.min(minLon, lon);
        maxLon = Math.max(maxLon, lon);
      }
  return Number.isFinite(minLat)
    ? { lat: (minLat + maxLat) / 2, lon: (minLon + maxLon) / 2 }
    : null;
}

/**
 * Reference cities offered for a region: its own preset cities, or (e.g. Dakhla-Oued Ed-Dahab, which has
 * none) the preset city nearest to the region's centre.
 */
export async function referenceCities(region: string, cities: City[]): Promise<City[]> {
  const own = citiesInRegion(region, cities);
  if (own.length > 0) return own;
  const centre = await regionCenter(region);
  const near = centre ? nearestCity(centre.lat, centre.lon, cities) : null;
  return near ? [near] : [];
}
