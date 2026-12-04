import { readFileSync } from "node:fs";
import { join } from "node:path";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { citiesSchema } from "@/lib/api/schemas";
import { apiRegionName, citiesInRegion, referenceCities } from "@/lib/terrascope/mappings";
import { REGIONS } from "@/lib/terrascope/regions";

import citiesFixture from "./fixtures/api/cities.ar.json";

/** The 22 preset cities as returned by GET /api/v1/cities (recorded). */
const cities = citiesSchema.parse(citiesFixture).cities;

describe("Explore regions → API reference cities", () => {
  beforeEach(() => {
    // loadBoundaries() fetches /data/*.geojson: serve the real files from public/.
    vi.stubGlobal(
      "fetch",
      vi.fn(async (url: string) => {
        const file = join(process.cwd(), "public", url.replace(/^\//, ""));
        return new Response(readFileSync(file, "utf8"), { status: 200 });
      }),
    );
  });
  afterEach(() => vi.unstubAllGlobals());

  it("maps the GeoJSON spelling of L'Oriental to the API's", () => {
    expect(apiRegionName("L'Oriental")).toBe("Oriental");
    expect(citiesInRegion("L'Oriental", cities).map((c) => c.name_fr)).toEqual(["Nador", "Oujda"]);
  });

  it("every Explore region resolves to at least one preset city", async () => {
    for (const region of REGIONS) {
      const list = await referenceCities(region, cities);
      expect(list.length, region).toBeGreaterThan(0);
    }
  });

  it("Dakhla-Oued Ed-Dahab has no preset city and falls back to the nearest one (Laâyoune)", async () => {
    expect(citiesInRegion("Dakhla-Oued Ed-Dahab", cities)).toEqual([]);
    const [nearest] = await referenceCities("Dakhla-Oued Ed-Dahab", cities);
    expect(nearest?.name_fr).toBe("Laâyoune");
  });
});
