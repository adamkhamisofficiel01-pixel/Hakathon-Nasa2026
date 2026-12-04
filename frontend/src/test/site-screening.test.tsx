import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, describe, expect, it, vi } from "vitest";

import { EntrepreneurPaths } from "@/components/explore/EntrepreneurPaths";
import { climateCell, footprintRadius } from "@/components/realestate/geometry";
import { SiteScreeningReport } from "@/components/realestate/SiteScreeningReport";
import { api } from "@/lib/api/endpoints";
import { apiKeys } from "@/lib/api/queries";
import { citiesSchema, metaSchema, siteScreeningSchema } from "@/lib/api/schemas";
import { fr } from "@/lib/i18n/messages/fr";

// Links render as plain anchors outside a router; the Leaflet map is not exercised in jsdom.
vi.mock("@tanstack/react-router", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@tanstack/react-router")>()),
  Link: ({
    children,
    to,
    search,
    className,
  }: {
    children: ReactNode;
    to: string;
    search?: Record<string, string | number>;
    className?: string;
  }) => (
    <a
      href={`${to}${search && Object.keys(search).length ? `?${new URLSearchParams(Object.entries(search).map(([k, v]) => [k, String(v)]))}` : ""}`}
      className={className}
    >
      {children}
    </a>
  ),
}));
vi.mock("@/components/realestate/SiteMap", () => ({
  SiteMap: ({ ariaLabel }: { ariaLabel: string }) => <div role="img" aria-label={ariaLabel} />,
}));

import cities from "./fixtures/api/cities.ar.json";
import meta from "./fixtures/api/meta.fr.json";

import meknesFixture from "./fixtures/api/site-screening.meknes.json";
import rabatFixture from "./fixtures/api/site-screening.rabat-nosoil.json";

/** Recorded GET /api/v1/site-screening responses (2026-11-15): Meknès (full data), Rabat (no soil, no NDVI). */
const meknes = siteScreeningSchema.parse(meknesFixture);
const rabat = siteScreeningSchema.parse(rabatFixture);

const ALWAYS_NOT_ASSESSED = [
  "flood_hazard",
  "seismic",
  "geotechnical",
  "zoning",
  "title",
  "utilities",
  "access",
  "groundwater",
  "contamination",
];

function keysOf(value: unknown, out: string[] = []): string[] {
  if (value && typeof value === "object") {
    for (const [k, v] of Object.entries(value)) {
      out.push(k);
      keysOf(v, out);
    }
  }
  return out;
}

describe("site screening contract", () => {
  it("parses the recorded responses", () => {
    expect(meknes.location.name).toBe("Meknès");
    expect(meknes.soil?.texture_group).toBe("medium");
    expect(meknes.vegetation?.pattern).toBe("most");
    expect(rabat.soil).toBeNull();
    expect(rabat.vegetation).toBeNull();
  });

  it("never carries a score or a safety verdict", () => {
    for (const fixture of [meknesFixture, rabatFixture]) {
      for (const key of keysOf(fixture)) {
        expect(key).not.toMatch(/score|safe|buildable|suitab|grade|rating/i);
      }
    }
  });

  it("always lists the topics without a dataset as not assessed, and missing data as missing", () => {
    for (const s of [meknes, rabat]) {
      const reasons = Object.fromEntries(s.not_assessed.map((n) => [n.code, n.reason]));
      for (const topic of ALWAYS_NOT_ASSESSED) expect(reasons[topic]).toBe("no_dataset");
    }
    const rabatMissing = rabat.not_assessed
      .filter((n) => n.reason === "missing_data")
      .map((n) => n.code);
    expect(rabatMissing).toEqual(expect.arrayContaining(["soil", "vegetation", "fire"]));
  });

  it("states the nature of every indicator", () => {
    expect(meknes.provenance.terrain.nature).toBe("measured");
    expect(meknes.provenance.soil.nature).toBe("modeled");
    expect(meknes.provenance.erosion.nature).toBe("derived");
  });
});

describe("site screening endpoint", () => {
  afterEach(() => vi.unstubAllGlobals());

  it("queries /api/v1/site-screening with the place and the area", async () => {
    const fetchMock = vi.fn(
      async () => new Response(JSON.stringify(meknesFixture), { status: 200 }),
    );
    vi.stubGlobal("fetch", fetchMock);
    const data = await api.siteScreening({ city_id: 13, ha: 2 }, { lang: "fr" });
    expect(data.query).toEqual({ city_id: 13, ha: 2 });
    const url = String((fetchMock.mock.calls[0] as unknown[])[0]);
    expect(url).toContain("/api/v1/site-screening?");
    expect(url).toContain("city_id=13");
    expect(url).toContain("ha=2");
    expect(url).toContain("lang=fr");
  });
});

const metaData = metaSchema.parse(meta);
const s = fr.screening;

function withApi(children: ReactNode) {
  const qc = new QueryClient({
    defaultOptions: { queries: { retry: false, staleTime: Infinity } },
  });
  qc.setQueryData(apiKeys.meta("fr"), metaData);
  qc.setQueryData(apiKeys.cities("fr"), citiesSchema.parse(cities));
  return <QueryClientProvider client={qc}>{children}</QueryClientProvider>;
}

describe("real-estate screening report", () => {
  it("keeps flood hazard not assessed and shows rainfall only as an observation", () => {
    render(withApi(<SiteScreeningReport data={meknes} onNew={() => {}} />));
    const flood = document.getElementById("re-sec-flood")!;
    expect(within(flood).getByText(s.flood.why, { exact: false })).toBeTruthy();
    expect(flood.textContent).toContain(s.flood.status);
    expect(flood.textContent).toContain("Observation, pas un aléa");
    expect(flood.textContent).toContain(s.flood.action);
  });

  it("says the soil data is not geotechnical, with the modelled values", () => {
    render(withApi(<SiteScreeningReport data={meknes} onNew={() => {}} />));
    const soil = document.getElementById("re-sec-soil")!;
    expect(soil.textContent).toContain(s.soil.notGeotech);
    expect(soil.textContent).toContain("limon argileux fin");
    expect(soil.textContent).toContain("38 / 19 / 43 %");
    expect(soil.textContent).toContain(s.sources.natures.modeled);
  });

  it("splits observed, to investigate and not assessed, and lists the 8 checks", () => {
    render(withApi(<SiteScreeningReport data={meknes} onNew={() => {}} />));
    const env = document.getElementById("re-sec-environment")!;
    for (const code of ["heavy_rain", "erosion", "farmland"] as const)
      expect(env.textContent).toContain(s.concern[code]);
    expect(env.textContent).toContain(s.na.flood_hazard);
    expect(env.textContent).toContain(s.na.seismic);
    expect(env.textContent).toContain("Altitude 355 m, pente 10,9 %");
    const checks = document.getElementById("re-sec-checklist")!;
    expect(within(checks).getAllByRole("listitem")).toHaveLength(8);
  });

  it("reports missing soil and vegetation instead of guessing (Rabat)", () => {
    render(withApi(<SiteScreeningReport data={rabat} onNew={() => {}} />));
    expect(document.getElementById("re-sec-soil")!.textContent).toContain(s.soil.missing);
    expect(document.getElementById("re-sec-vegetation")!.textContent).toContain(
      s.vegetation.missing,
    );
    expect(document.getElementById("re-sec-environment")!.textContent).toContain(s.na.soil);
  });

  it("never claims a site is safe or buildable, and gives no score", () => {
    for (const data of [meknes, rabat]) {
      const { container, unmount } = render(
        withApi(<SiteScreeningReport data={data} onNew={() => {}} />),
      );
      // The only sentences allowed to name safety or buildability are the disclaimers that deny it.
      const text = (container.textContent ?? "").split(s.certify).join(" ");
      expect(text).not.toMatch(/constructible|\bsûr\b|sans risque|sans danger|score|\/ ?100/i);
      unmount();
    }
  });

  it("links to the agricultural check for the same place and area", () => {
    render(withApi(<SiteScreeningReport data={meknes} onNew={() => {}} />));
    expect(screen.getByRole("link", { name: new RegExp(s.toAgri) }).getAttribute("href")).toBe(
      "/diagnostic?city=13&ha=2",
    );
  });
});

describe("site map geometry", () => {
  it("uses the backend NASA POWER cell (0.5° × 0.625°) around the snapped point", () => {
    const c = climateCell(33.8935, -5.5473, { lat_step: 0.5, lon_step: 0.625 });
    expect(c.south).toBeCloseTo(33.75);
    expect(c.north).toBeCloseTo(34.25);
    expect(c.west).toBeCloseTo(-5.9375);
    expect(c.east).toBeCloseTo(-5.3125);
  });

  it("draws a circle with the plot's area", () => {
    const r = footprintRadius(2);
    expect(Math.PI * r * r).toBeCloseTo(20_000);
  });
});

describe("entrepreneur paths", () => {
  it("offers both investment paths on the region's reference city", async () => {
    render(withApi(<EntrepreneurPaths region="Marrakech-Safi" />));
    const agri = await screen.findByRole("link", { name: new RegExp(fr.invest.agri.cta) });
    const realEstate = screen.getByRole("link", { name: new RegExp(fr.invest.realEstate.cta) });
    expect(agri.getAttribute("href")).toMatch(/^\/diagnostic\?city=\d+$/);
    expect(realEstate.getAttribute("href")).toMatch(/^\/diagnostic-immobilier\?city=\d+$/);
    expect(agri.getAttribute("href")!.split("=")[1]).toBe(
      realEstate.getAttribute("href")!.split("=")[1],
    );
  });
});
