import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { render, screen } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";

import { LandCheckReport } from "@/components/landcheck/LandCheckReport";
import {
  curvePoints,
  levelFromClass,
  makeFormat,
  roundHalfUp,
} from "@/components/landcheck/format";
import { apiKeys, fillPlaceholders } from "@/lib/api/queries";
import { landCheckSchema, metaSchema } from "@/lib/api/schemas";

// The report links to the planner; outside a router, render that link as a plain anchor.
vi.mock("@tanstack/react-router", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@tanstack/react-router")>()),
  Link: ({ children, to }: { children: ReactNode; to: string }) => <a href={to}>{children}</a>,
}));

import meknesFixture from "./fixtures/api/land-check.meknes.json";
import meta from "./fixtures/api/meta.fr.json";
import rabatFixture from "./fixtures/api/land-check.rabat-nosoil.json";

/** Recorded /api/v1 responses (Meknès with soil; Rabat without soil during the SoilGrids outage). */
const metaData = metaSchema.parse(meta);
const meknes = landCheckSchema.parse(meknesFixture);
const rabat = landCheckSchema.parse(rabatFixture);
const L = (k: string, p?: Record<string, string | number>) =>
  fillPlaceholders(String(metaData.labels[k] ?? ""), p);

function withApi(children: ReactNode) {
  const qc = new QueryClient({
    defaultOptions: { queries: { retry: false, staleTime: Infinity } },
  });
  qc.setQueryData(apiKeys.meta("fr"), metaData);
  return <QueryClientProvider client={qc}>{children}</QueryClientProvider>;
}

describe("land check contract", () => {
  it("parses both recorded reports", () => {
    expect(meknes.report.summary.class).toBeTruthy();
    expect(rabat.report.soil).toBeNull();
    expect(rabat.report.not_assessed).toContain("soil");
  });

  it("every code the reports use has a server label (D6a wording parity)", () => {
    for (const r of [meknes.report, rabat.report]) {
      const keys = [
        `lc_class_${r.summary.class}`,
        ...(r.summary.limiting
          ? [`lc_f_${r.summary.limiting}`, `lc_lim_${r.summary.limiting}`]
          : ["lc_lim_none"]),
        ...r.summary.opportunities.map((o) => `lc_opp_${o.code}`),
        ...r.summary.confidence.reasons.map((c) => `lc_cr_${c.code}`),
        `lc_conf_${r.summary.confidence.level}`,
        ...Object.values(r.crops).flatMap((row) =>
          [row.rainfed, row.irrigated].flatMap((c) => (c?.limiting ? [`lc_f_${c.limiting}`] : [])),
        ),
        ...(r.terrain ? [`lc_slope_${r.terrain.class}`] : []),
        ...(r.soil ? [`texgrp_${r.soil.texture_group}`, `lc_tex_${r.soil.texture_group}`] : []),
        ...[
          "groundwater",
          "rights",
          "salinity",
          "title",
          "access",
          "market",
          "price",
          "permit",
          "micro",
        ].map((k) => `lc_cannot_${k}`),
        ...["lab", "abh", "wells", "title", "visit", "onca"].map((k) => `lc_check_${k}`),
      ];
      for (const key of keys) expect(metaData.labels[key], key).toBeTruthy();
    }
  });

  it("serves the sources table", () => {
    expect(metaData.land_check?.datasets.map((d) => d.key)).toContain("nasa_power");
  });
});

describe("land check formatting (same figures as the Blade report)", () => {
  it("rounds like PHP number_format", () => {
    expect(roundHalfUp(15.85, 1)).toBe("15.9");
    expect(roundHalfUp(2.675, 2)).toBe("2.68");
    expect(roundHalfUp(0.0372, 3)).toBe("0.037");
    expect(roundHalfUp(18000, 0)).toBe("18000");
  });

  it("formats French and Arabic like the Blade view", () => {
    const fr = makeFormat("fr");
    const ar = makeFormat("ar");
    expect(fr.n(18000)).toBe("18 000");
    expect(fr.n(15.85, 1)).toBe("15,9");
    expect(ar.n(18000)).toBe("18,000");
    expect(fr.signed(0.27, 2)).toBe("+0,27");
    expect(fr.signed(-6, 0)).toBe("−6");
    expect(fr.n(null)).toBe("–");
    expect(fr.join(["a", "b"])).toBe("a, b");
    expect(ar.join(["a", "b"])).toBe("a، b");
    expect(fr.hectares(12.5)).toBe("12,5");
    expect(fr.hectares(5)).toBe("5");
  });

  it("maps classes to risk levels like the Blade view", () => {
    expect([null, "S1", "S2", "S3", "N"].map(levelFromClass)).toEqual([
      "na",
      "low",
      "moderate",
      "high",
      "high",
    ]);
  });

  it("reads NDVI curves given as lists or as slot objects", () => {
    expect(curvePoints([0.2, null])).toEqual([
      [0, 0.2],
      [1, null],
    ]);
    expect(curvePoints({ "3": 0.5 })).toEqual([[3, 0.5]]);
  });
});

describe("LandCheckReport", () => {
  it("renders the nine sections with the server's wording", () => {
    render(withApi(<LandCheckReport data={meknes} onNew={vi.fn()} />));
    for (const k of [
      "summary",
      "soil",
      "climate",
      "water",
      "risks",
      "potential",
      "cannot",
      "checks",
      "sources",
    ]) {
      expect(
        screen.getByRole("heading", { name: new RegExp(escape(L(`lc_s_${k}`))) }),
      ).toBeInTheDocument();
    }
    expect(screen.getByText(L(`lc_class_${meknes.report.summary.class}`))).toBeInTheDocument();
    expect(screen.getByText(L("lc_disclaimer"))).toBeInTheDocument();
    expect(screen.getByText(L("lc_check_abh"))).toBeInTheDocument();
  });

  it("shows 'not assessed' instead of crashing when soil (and fire) data are missing", () => {
    render(withApi(<LandCheckReport data={rabat} onNew={vi.fn()} />));
    expect(screen.getByText(new RegExp(escape(L("lc_soil_missing"))))).toBeInTheDocument();
    expect(screen.getAllByText(L("lc_not_assessed")).length).toBeGreaterThan(0);
    expect(screen.getByText(L("lc_risk_fire_method_na"))).toBeInTheDocument();
  });
});

function escape(s: string) {
  return s.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
}
