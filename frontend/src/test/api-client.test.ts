import { afterEach, describe, expect, it, vi } from "vitest";

import { apiGet, apiUrl, toQueryString } from "@/lib/api/client";
import { api } from "@/lib/api/endpoints";
import { ApiError } from "@/lib/api/errors";
import {
  planQueryFromSearch,
  searchFromPlanQuery,
  validatePlannerSearch,
} from "@/lib/api/planSearch";
import { fillPlaceholders, normalizePlanQuery } from "@/lib/api/queries";
import {
  citiesSchema,
  locationSchema,
  metaSchema,
  planSchema,
  trendMapSchema,
  trendSchema,
} from "@/lib/api/schemas";

import cities from "./fixtures/api/cities.ar.json";
import error422 from "./fixtures/api/error-422.json";
import location from "./fixtures/api/location.json";
import meta from "./fixtures/api/meta.fr.json";
import plan from "./fixtures/api/plan.meknes.json";
import trend from "./fixtures/api/trend.meknes.json";
import trendsMap from "./fixtures/api/trends-map.json";

/** Fixtures are real /api/v1 responses recorded from the Laravel backend (Meknès, 2026-11-15). */
describe("API contract (recorded Laravel responses)", () => {
  it.each([
    ["meta", metaSchema, meta],
    ["cities", citiesSchema, cities],
    ["location", locationSchema, location],
    ["plan", planSchema, plan],
    ["trend", trendSchema, trend],
    ["trends/map", trendMapSchema, trendsMap],
  ] as const)("%s matches its schema", (_, schema, fixture) => {
    const parsed = schema.safeParse(fixture);
    if (!parsed.success) console.error(parsed.error.issues.slice(0, 5));
    expect(parsed.success).toBe(true);
  });

  it("plan has three ranked rotations of three seasons, with scores and confidence", () => {
    const p = planSchema.parse(plan);
    expect(p.rotations).toHaveLength(3);
    expect(p.rotations.map((r) => r.rank)).toEqual([1, 2, 3]);
    for (const r of p.rotations) {
      expect(r.sequence).toHaveLength(3);
      expect(r.score).toBeGreaterThanOrEqual(0);
      expect(r.score).toBeLessThanOrEqual(100);
      expect(r.explanation.length).toBeGreaterThan(0);
      for (const crop of r.sequence) expect(p.crops[crop]).toBeDefined();
    }
    expect(p.rejected.count).toBeGreaterThan(0);
  });

  it("meta exposes the 12 textures, the 14 crops and the planner labels", () => {
    const m = metaSchema.parse(meta);
    expect(m.textures).toHaveLength(12);
    expect(Object.keys(m.crops)).toHaveLength(14);
    for (const key of [
      "plan_btn",
      "step1_title",
      "crit_soil",
      "scn_dry",
      "why_not_title",
      "rejected_title",
    ]) {
      expect(m.labels[key], key).toBeTruthy();
    }
  });
});

describe("API client", () => {
  afterEach(() => vi.unstubAllGlobals());

  it("builds query strings without empty values and with 1/0 booleans", () => {
    expect(
      toQueryString({
        city_id: 13,
        texture: undefined,
        ph: null,
        om: "",
        irrigated: true,
        x: false,
      }),
    ).toBe("city_id=13&irrigated=1&x=0");
    expect(apiUrl("/plan", { city_id: 1 })).toMatch(/\/api\/v1\/plan\?city_id=1$/);
  });

  it("sends the language and parses a valid response", async () => {
    const fetchMock = vi
      .fn()
      .mockResolvedValue(new Response(JSON.stringify(location), { status: 200 }));
    vi.stubGlobal("fetch", fetchMock);

    const data = await api.location(13, { lang: "ary" });

    expect(data.city.name).toBe("Meknès");
    const url = String(fetchMock.mock.calls[0]?.[0]);
    expect(url).toContain("/api/v1/location?city_id=13&lang=ary");
  });

  it("turns a 422 into a validation error carrying the localized field messages", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn().mockResolvedValue(new Response(JSON.stringify(error422), { status: 422 })),
    );

    const err = await api.plan({ city_id: 0 }, { lang: "fr" }).catch((e: unknown) => e);

    expect(err).toBeInstanceOf(ApiError);
    expect((err as ApiError).kind).toBe("validation");
    expect((err as ApiError).fieldErrors["city_id"]?.[0]).toBeTruthy();
    expect((err as ApiError).message).toBe(error422.message);
  });

  it.each([
    [429, "rate-limit"],
    [502, "upstream"],
    [500, "server"],
  ] as const)("maps HTTP %s to %s", async (status, kind) => {
    vi.stubGlobal(
      "fetch",
      vi.fn().mockResolvedValue(new Response(JSON.stringify({ message: "x" }), { status })),
    );
    const err = (await api.cities({ lang: "fr" }).catch((e: unknown) => e)) as ApiError;
    expect(err.kind).toBe(kind);
    expect(err.retryable).toBe(kind !== "server");
  });

  it("reports a network failure and a contract mismatch distinctly", async () => {
    vi.stubGlobal("fetch", vi.fn().mockRejectedValue(new TypeError("Failed to fetch")));
    expect(((await api.meta({ lang: "fr" }).catch((e: unknown) => e)) as ApiError).kind).toBe(
      "network",
    );

    vi.stubGlobal(
      "fetch",
      vi
        .fn()
        .mockResolvedValue(new Response(JSON.stringify({ unexpected: true }), { status: 200 })),
    );
    vi.spyOn(console, "error").mockImplementation(() => {});
    expect(((await api.meta({ lang: "fr" }).catch((e: unknown) => e)) as ApiError).kind).toBe(
      "invalid-response",
    );
  });

  it("times out instead of waiting forever", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(
        (_url: string, init: RequestInit) =>
          new Promise((_, reject) =>
            init.signal?.addEventListener("abort", () =>
              reject(new DOMException("aborted", "AbortError")),
            ),
          ),
      ),
    );
    const err = (await apiGet("/meta", metaSchema, { lang: "fr", timeoutMs: 20 }).catch(
      (e: unknown) => e,
    )) as ApiError;
    expect(err.kind).toBe("timeout");
  });
});

describe("labels and shared plan URLs", () => {
  it("fills Laravel placeholders, longest key first", () => {
    expect(fillPlaceholders("Saison :season", { season: "2026–2027" })).toBe("Saison 2026–2027");
    expect(fillPlaceholders(":met saisons sur :total", { met: 22, total: 45 })).toBe(
      "22 saisons sur 45",
    );
    expect(fillPlaceholders("Option :n", { n: 1, name: "x" })).toBe("Option 1");
  });

  it("reads a Blade-style share link and writes it back", () => {
    const search = validatePlannerSearch({
      city: "13",
      texture: "clay_loam",
      ph: "8",
      om: "medium",
      last: "soft_wheat",
      irrigated: "0",
      w_soil: "70",
      plan: "1",
    });
    const q = planQueryFromSearch(search);
    expect(q).toEqual({
      city_id: 13,
      texture: "clay_loam",
      ph: 8,
      om: "medium",
      om_pct: undefined,
      soil_source: undefined,
      last: "soft_wheat",
      before: undefined,
      irrigated: false,
      w_soil: 70,
      w_water: 50,
      w_stability: 50,
    });
    expect(searchFromPlanQuery(q!, true)).toMatchObject({
      city: 13,
      plan: 1,
      irrigated: 0,
      w_soil: 70,
    });
  });

  it("drops invalid URL values instead of guessing", () => {
    const s = validatePlannerSearch({ city: "abc", ph: "99", om: "lots", w_water: "-5" });
    expect(s.city).toBeUndefined();
    expect(s.ph).toBeUndefined();
    expect(s.om).toBeUndefined();
    expect(s.w_water).toBeUndefined();
    expect(planQueryFromSearch(s)).toBeNull();
  });

  it("a lab organic-matter value replaces the class", () => {
    const q = planQueryFromSearch(validatePlannerSearch({ city: 1, om: "low", om_pct: "2.4" }));
    expect(q?.om).toBeUndefined();
    expect(q?.om_pct).toBe(2.4);
  });

  it("equal plans share one cache key whatever the key order", () => {
    expect(normalizePlanQuery({ w_soil: 50, city_id: 1, texture: undefined })).toEqual({
      city_id: 1,
      w_soil: 50,
    });
    expect(JSON.stringify(normalizePlanQuery({ b: 1, a: 2 } as never))).toBe('{"a":2,"b":1}');
  });
});
