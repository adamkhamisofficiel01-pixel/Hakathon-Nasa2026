import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";

import { PlanResults } from "@/components/planner/PlanResults";
import { defaultForm, soilSource, toPlanQuery, withSoil } from "@/components/planner/formState";
import { apiKeys } from "@/lib/api/queries";
import { locationSchema, metaSchema, planSchema } from "@/lib/api/schemas";

import locationFixture from "./fixtures/api/location.json";
import metaFixture from "./fixtures/api/meta.fr.json";
import planFixture from "./fixtures/api/plan.meknes.json";

const meta = metaSchema.parse(metaFixture);
const plan = planSchema.parse(planFixture);

/** Labels come from the recorded French /meta response, as in the app. */
function withApi(children: ReactNode) {
  const qc = new QueryClient({
    defaultOptions: { queries: { retry: false, staleTime: Infinity } },
  });
  qc.setQueryData(apiKeys.meta("fr"), meta);
  return <QueryClientProvider client={qc}>{children}</QueryClientProvider>;
}

describe("PlanResults (recorded Laravel plan for Meknès)", () => {
  it("shows the three rotations exactly as the API ranked and scored them", () => {
    render(withApi(<PlanResults plan={plan} onEdit={vi.fn()} />));

    const cards = screen.getAllByRole("article");
    expect(cards).toHaveLength(3);
    plan.rotations.forEach((r, i) => {
      const card = within(cards[i]!);
      const score = cards[i]!.querySelector(`#rotation-${r.rank} span`);
      expect(score?.textContent).toBe(String(r.score));
      for (const key of r.sequence)
        expect(card.getAllByText(plan.crops[key]!.name).length).toBeGreaterThan(0);
      for (const sentence of r.explanation) expect(card.getByText(sentence)).toBeInTheDocument();
      expect(card.getByText(r.confidence.text)).toBeInTheDocument();
    });
  });

  it("shows the server's labels, the climate shift, why-not and the caveat", () => {
    render(withApi(<PlanResults plan={plan} onEdit={vi.fn()} />));

    expect(
      screen.getByRole("heading", { name: meta.labels["results_title"] as string }),
    ).toBeInTheDocument();
    expect(screen.getByText(meta.labels["shift_title"] as string)).toBeInTheDocument();
    expect(screen.getByText(plan.climate.season_rain!.recent)).toBeInTheDocument();
    const firstWhy = Object.values(plan.why_not)[0]!;
    expect(screen.getByText(firstWhy.text)).toBeInTheDocument();
    expect(screen.getByText(plan.caveat)).toBeInTheDocument();
  });
});

describe("planner form → API query (same rules as the Blade planner)", () => {
  const soil = locationSchema.parse(locationFixture).soil;

  it("an untouched SoilGrids prefill is sent as soil_source=soilgrids", () => {
    const form = withSoil(defaultForm(), soil);
    const q = toPlanQuery(13, form, soil !== null);
    expect(q.soil_source).toBe(soil ? "soilgrids" : "none");
    if (soil) {
      expect(q.texture).toBe(soil.texture);
      expect(q.ph).toBe(soil.ph);
      expect(q.om).toBe(soil.organic_matter);
    }
    expect(q.last).toBe("durum_wheat");
    expect(q).toMatchObject({ irrigated: false, w_soil: 50, w_water: 50, w_stability: 50 });
  });

  it("an edited value or a lab result makes it mixed; no grid makes it farmer; nothing makes it none", () => {
    const base = withSoil(defaultForm(), { ...soil!, texture: "loam" });
    expect(
      soilSource({ ...base, texture: "clay", edited: { ...base.edited, texture: true } }, true),
    ).toBe("mixed");
    expect(soilSource({ ...base, labOm: "2.1" }, true)).toBe("mixed");
    expect(soilSource({ ...base }, false)).toBe("farmer");
    expect(soilSource({ ...defaultForm() }, false)).toBe("none");
  });

  it("a lab pH replaces the slider value and an unknown pH is not sent", () => {
    const form = { ...withSoil(defaultForm(), soil), labPh: "6,4" };
    expect(toPlanQuery(13, form, true).ph).toBe(6.4);
    expect(toPlanQuery(13, { ...defaultForm(), phKnown: false }, false).ph).toBeUndefined();
  });
});
