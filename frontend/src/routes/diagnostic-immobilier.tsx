import { createFileRoute } from "@tanstack/react-router";
import { z } from "zod";

import { RealEstateView, type RealEstateSearch } from "@/components/realestate/RealEstateView";

/** Same place and area query as the agricultural land check; report=1 shows the result. */
const searchSchema = z.object({
  city: z.coerce.number().int().positive().optional().catch(undefined),
  ha: z.coerce.number().min(0.1).max(1000).optional().catch(undefined),
  report: z
    .union([z.literal("1"), z.literal(1), z.literal(true)])
    .transform(() => 1 as const)
    .optional()
    .catch(undefined),
});

export const Route = createFileRoute("/diagnostic-immobilier")({
  validateSearch: (search: Record<string, unknown>): RealEstateSearch => searchSchema.parse(search),
  head: () => ({
    meta: [
      { title: "Diagnostic immobilier — TerraScope" },
      {
        name: "description",
        content:
          "Premier tri environnemental d'un terrain au Maroc avant un projet de construction : relief, sol, végétation et vérifications à faire. Ne certifie pas la constructibilité.",
      },
      { property: "og:title", content: "Diagnostic immobilier — TerraScope" },
      { property: "og:type", content: "website" },
    ],
  }),
  component: RealEstateRoute,
});

function RealEstateRoute() {
  const search = Route.useSearch();
  const navigate = Route.useNavigate();
  return (
    <RealEstateView
      search={search}
      navigate={(next, replace = false) => void navigate({ search: next, replace })}
    />
  );
}
