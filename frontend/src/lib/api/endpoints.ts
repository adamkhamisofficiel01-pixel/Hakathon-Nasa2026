import { apiGet, apiPost, type QueryParams, type RequestOptions } from "./client";
import { FIELD_TIMEOUT_MS } from "./config";
import {
  citiesSchema,
  landCheckSchema,
  locationSchema,
  metaSchema,
  planSchema,
  siteScreeningSchema,
  trendMapSchema,
  trendSchema,
} from "./schemas";

/** Inputs of GET /api/v1/plan, named exactly like the Laravel query (they are also the shareable URL). */
export interface PlanQuery {
  city_id: number;
  texture?: string | undefined;
  ph?: number | undefined;
  om?: "low" | "medium" | "high" | undefined;
  /** Lab result in % organic matter; the server derives the class and ignores `om`. */
  om_pct?: number | undefined;
  soil_source?: "soilgrids" | "farmer" | "mixed" | "none" | undefined;
  last?: string | undefined;
  before?: string | undefined;
  irrigated?: boolean | undefined;
  w_soil?: number | undefined;
  w_water?: number | undefined;
  w_stability?: number | undefined;
}

export const api = {
  meta: (o: RequestOptions) => apiGet("/meta", metaSchema, o),
  cities: (o: RequestOptions) => apiGet("/cities", citiesSchema, o),
  location: (cityId: number, o: RequestOptions) =>
    apiGet("/location", locationSchema, { ...o, params: { city_id: cityId } }),
  /** A pin on the map: snapped to the NASA POWER grid; the first time, the server downloads its data (≤ ~90 s). */
  field: (lat: number, lon: number, o: RequestOptions) =>
    apiPost("/field", locationSchema, { timeoutMs: FIELD_TIMEOUT_MS, ...o, body: { lat, lon } }),
  plan: (q: PlanQuery, o: RequestOptions) =>
    apiGet("/plan", planSchema, { ...o, params: q as unknown as QueryParams }),
  trend: (cityId: number, o: RequestOptions) =>
    apiGet("/trend", trendSchema, { ...o, params: { city_id: cityId } }),
  trendsMap: (o: RequestOptions) => apiGet("/trends/map", trendMapSchema, o),
  /** Land check of a stored location (a new field is created first with `field`). May fetch terrain once (≤ 15 s). */
  landCheck: (q: LandCheckQuery, o: RequestOptions) =>
    apiGet("/land-check", landCheckSchema, {
      timeoutMs: 60_000,
      ...o,
      params: { city_id: q.city_id, ha: q.ha, irrigated: q.irrigated },
    }),
  /** Database first; may fetch the relief once (Open Topo Data, ≤ 15 s) for a new map point. */
  siteScreening: (q: SiteScreeningQuery, o: RequestOptions) =>
    apiGet("/site-screening", siteScreeningSchema, {
      timeoutMs: 30_000,
      ...o,
      params: { city_id: q.city_id, ha: q.ha },
    }),
};

/** Inputs of GET /api/v1/site-screening (a stored location and the plot area in hectares). */
export interface SiteScreeningQuery {
  city_id: number;
  ha: number;
}

/** Inputs of GET /api/v1/land-check (by stored location; same names as the Laravel query). */
export interface LandCheckQuery {
  city_id: number;
  ha: number;
  irrigated: boolean;
}
