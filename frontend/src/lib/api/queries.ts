import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useCallback } from "react";

import { useI18n } from "@/lib/i18n";
import { api, type LandCheckQuery, type PlanQuery, type SiteScreeningQuery } from "./endpoints";
import { isApiError } from "./errors";
import type { LocationPayload, Meta } from "./schemas";

/**
 * React Query hooks for the TERRA SCOPE API. Every key carries the language, because the server writes
 * names and sentences in it. Queries only run in the browser (React Query does not fetch during SSR),
 * so the server-rendered shell never waits for Laravel.
 */
export const apiKeys = {
  meta: (lang: string) => ["api", lang, "meta"] as const,
  cities: (lang: string) => ["api", lang, "cities"] as const,
  location: (lang: string, id: number) => ["api", lang, "location", id] as const,
  plan: (lang: string, q: PlanQuery) => ["api", lang, "plan", normalizePlanQuery(q)] as const,
  trend: (lang: string, id: number) => ["api", lang, "trend", id] as const,
  trendsMap: (lang: string) => ["api", lang, "trends-map"] as const,
  landCheck: (lang: string, q: LandCheckQuery) =>
    ["api", lang, "land-check", q.city_id, q.ha, q.irrigated] as const,
  siteScreening: (lang: string, q: SiteScreeningQuery) =>
    ["api", lang, "site-screening", q.city_id, q.ha] as const,
};

const DAY = 24 * 60 * 60 * 1000;

/** Retry once on a transient upstream / network problem; never on 4xx or contract errors. */
function retryTransient(failureCount: number, error: unknown) {
  return (
    failureCount < 1 && isApiError(error) && (error.kind === "upstream" || error.kind === "network")
  );
}

/** Stable key order and no empty values, so equal plans share one cache entry. */
export function normalizePlanQuery(q: PlanQuery): PlanQuery {
  const out: Record<string, unknown> = {};
  for (const key of Object.keys(q).sort()) {
    const v = (q as unknown as Record<string, unknown>)[key];
    if (v !== undefined && v !== null && v !== "") out[key] = v;
  }
  return out as unknown as PlanQuery;
}

export function useMeta() {
  const { lang } = useI18n();
  return useQuery({
    queryKey: apiKeys.meta(lang),
    queryFn: ({ signal }) => api.meta({ lang, signal }),
    staleTime: Infinity,
    gcTime: DAY,
    retry: retryTransient,
    placeholderData: keepPreviousData, // keep the previous language's labels while the new ones load
  });
}

export function useCities() {
  const { lang } = useI18n();
  return useQuery({
    queryKey: apiKeys.cities(lang),
    queryFn: ({ signal }) => api.cities({ lang, signal }),
    staleTime: 60 * 60 * 1000,
    retry: retryTransient,
    placeholderData: keepPreviousData,
  });
}

export function useLocationData(cityId: number | null) {
  const { lang } = useI18n();
  return useQuery({
    queryKey: apiKeys.location(lang, cityId ?? -1),
    queryFn: ({ signal }) => api.location(cityId as number, { lang, signal, timeoutMs: 60_000 }),
    enabled: cityId !== null,
    staleTime: 10 * 60 * 1000,
    retry: retryTransient,
  });
}

/** Map pin → NASA grid cell. Never retried automatically (it may take a minute and is rate limited). */
export function useCreateField() {
  const { lang } = useI18n();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ lat, lon }: { lat: number; lon: number }) => api.field(lat, lon, { lang }),
    onSuccess: (data: LocationPayload) => {
      qc.setQueryData(apiKeys.location(lang, data.city.id), data);
    },
  });
}

export function usePlan(query: PlanQuery | null) {
  const { lang } = useI18n();
  return useQuery({
    queryKey: query ? apiKeys.plan(lang, query) : ["api", lang, "plan", "idle"],
    queryFn: ({ signal }) => api.plan(query as PlanQuery, { lang, signal, timeoutMs: 60_000 }),
    enabled: query !== null,
    staleTime: 60 * 60 * 1000,
    retry: retryTransient,
    placeholderData: keepPreviousData, // re-translate in place when the language changes
  });
}

export function useTrend(cityId: number | null) {
  const { lang } = useI18n();
  return useQuery({
    queryKey: apiKeys.trend(lang, cityId ?? -1),
    queryFn: ({ signal }) => api.trend(cityId as number, { lang, signal, timeoutMs: 60_000 }),
    enabled: cityId !== null,
    staleTime: DAY,
    retry: retryTransient,
    placeholderData: keepPreviousData,
  });
}

export function useTrendsMap() {
  const { lang } = useI18n();
  return useQuery({
    queryKey: apiKeys.trendsMap(lang),
    queryFn: ({ signal }) => api.trendsMap({ lang, signal }),
    staleTime: DAY,
    retry: retryTransient,
    placeholderData: keepPreviousData,
  });
}

export function useLandCheck(query: LandCheckQuery | null) {
  const { lang } = useI18n();
  return useQuery({
    queryKey: query ? apiKeys.landCheck(lang, query) : ["api", lang, "land-check", "idle"],
    queryFn: ({ signal }) => api.landCheck(query as LandCheckQuery, { lang, signal }),
    enabled: query !== null,
    staleTime: 60 * 60 * 1000,
    retry: retryTransient,
    placeholderData: keepPreviousData,
  });
}

/** Real-estate preliminary screening of a stored location (no score, no "safe" verdict). */
export function useSiteScreening(query: SiteScreeningQuery | null) {
  const { lang } = useI18n();
  return useQuery({
    queryKey: query ? apiKeys.siteScreening(lang, query) : ["api", lang, "site-screening", "idle"],
    queryFn: ({ signal }) => api.siteScreening(query as SiteScreeningQuery, { lang, signal }),
    enabled: query !== null,
    staleTime: 60 * 60 * 1000,
    retry: retryTransient,
    placeholderData: keepPreviousData,
  });
}

/**
 * Server-translated interface labels (lang/{fr,ar,ary}/ui.php, the same wording as the Blade pages).
 * `label("results_for", { city: "Agadir" })` fills Laravel ":placeholders". Missing keys return "".
 */
export function useLabels() {
  const meta = useMeta();
  const labels = meta.data?.labels;
  const label = useCallback(
    (key: string, params?: Record<string, string | number>) => {
      const value = labels?.[key];
      return typeof value === "string" ? fillPlaceholders(value, params) : "";
    },
    [labels],
  );
  const list = useCallback(
    (key: string): string[] => {
      const value = labels?.[key];
      return Array.isArray(value) ? value : [];
    },
    [labels],
  );
  return { label, list, meta: meta.data as Meta | undefined, ready: Boolean(labels), query: meta };
}

/** Laravel replacement rules: longest key first; `:Key` capitalizes, `:KEY` upper-cases. */
export function fillPlaceholders(template: string, params?: Record<string, string | number>) {
  if (!params) return template;
  let out = template;
  for (const key of Object.keys(params).sort((a, b) => b.length - a.length)) {
    const v = String(params[key]);
    out = out
      .replaceAll(`:${key.toUpperCase()}`, v.toUpperCase())
      .replaceAll(
        `:${key.charAt(0).toUpperCase()}${key.slice(1)}`,
        v.charAt(0).toUpperCase() + v.slice(1),
      )
      .replaceAll(`:${key}`, v);
  }
  return out;
}
