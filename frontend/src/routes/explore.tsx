import { createFileRoute } from "@tanstack/react-router";
import { z } from "zod";

import { ExploreView, type ExploreSearch } from "@/components/explore/ExploreView";
import { REGIONS } from "@/lib/terrascope/regions";

/** Optional entry state (?profil=&region=), used by the entrepreneur tools' breadcrumbs to come back. */
const searchSchema = z.object({
  profil: z.enum(["agriculteur", "entrepreneur"]).optional().catch(undefined),
  region: z.enum(REGIONS).optional().catch(undefined),
});

export const Route = createFileRoute("/explore")({
  validateSearch: (search: Record<string, unknown>): ExploreSearch => searchSchema.parse(search),
  head: () => ({
    meta: [
      { title: "Explore — TerraScope" },
      {
        name: "description",
        content: "Explorez les territoires sur une carte interactive avec TerraScope.",
      },
      { property: "og:title", content: "Explore — TerraScope" },
      { property: "og:description", content: "Explorez les territoires sur une carte interactive avec TerraScope." },
      { property: "og:type", content: "website" },
      { name: "twitter:card", content: "summary_large_image" },
    ],
  }),
  component: ExploreRoute,
});

function ExploreRoute() {
  const search = Route.useSearch();
  const navigate = Route.useNavigate();
  return (
    <ExploreView
      search={search}
      onSearchChange={(next) => void navigate({ search: next, replace: true, resetScroll: false })}
    />
  );
}
