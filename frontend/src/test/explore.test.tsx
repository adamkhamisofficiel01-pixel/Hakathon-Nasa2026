import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";

import { FarmerExperience } from "@/components/explore/FarmerExperience";
import { CONTENT_PACKS } from "@/lib/i18n/content";
import { MESSAGES } from "@/lib/i18n";
import { metaSchema } from "@/lib/api/schemas";
import { CROP_CATEGORIES, CROPS } from "@/lib/terrascope/crops";
import { PLANNER_CROPS } from "@/lib/terrascope/mappings";

import meta from "./fixtures/api/meta.fr.json";

vi.mock("@tanstack/react-router", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@tanstack/react-router")>()),
  Link: ({ children, to }: { children: ReactNode; to: string }) => <a href={to}>{children}</a>,
}));

function withQuery(children: ReactNode) {
  return <QueryClientProvider client={new QueryClient()}>{children}</QueryClientProvider>;
}

describe("Explore crop catalogue", () => {
  it("has a label for every crop category in the four languages", () => {
    for (const [lang, messages] of Object.entries(MESSAGES)) {
      for (const cat of CROP_CATEGORIES)
        expect(messages.cropCategory[cat], `${lang}.${cat}`).toBeTruthy();
    }
  });

  it("has Arabic and Darija text for all 29 crops", () => {
    expect(CROPS).toHaveLength(29);
    for (const lang of ["ar", "ary"] as const) {
      const missing = CROPS.filter((c) => !CONTENT_PACKS[lang].crops[c.id]).map((c) => c.id);
      expect(missing, lang).toEqual([]);
    }
  });

  it("links to the planner only crops the planner really scores", () => {
    const plannerKeys = Object.keys(metaSchema.parse(meta).crops);
    for (const [exploreId, plannerKey] of Object.entries(PLANNER_CROPS)) {
      expect(
        CROPS.some((c) => c.id === exploreId),
        exploreId,
      ).toBe(true);
      expect(plannerKeys, plannerKey).toContain(plannerKey);
    }
    expect(PLANNER_CROPS["petits-pois"]).toBeUndefined(); // green pea ≠ the planner's dry field pea
  });

  // Renders the 29 cards once per category filter: slow when the whole suite runs in parallel.
  it("shows all 29 crops in six groups, and each category filter", { timeout: 15_000 }, () => {
    render(withQuery(<FarmerExperience />));
    expect(
      screen.getAllByRole("button", { name: /./ }).filter((b) => b.className.includes("ts-card")),
    ).toHaveLength(29);

    for (const cat of CROP_CATEGORIES) {
      const count = CROPS.filter((c) => c.category === cat).length;
      const chip = screen
        .getAllByRole("button", { name: new RegExp(MESSAGES.fr.cropCategory[cat]) })
        .find((b) => b.hasAttribute("aria-pressed"))!;
      fireEvent.click(chip);
      const cards = screen.getAllByRole("button").filter((b) => b.className.includes("ts-card"));
      expect(cards, cat).toHaveLength(count);
      expect(within(cards[0]!).getByText(MESSAGES.fr.cropCategory[cat])).toBeInTheDocument();
    }
  });
});
