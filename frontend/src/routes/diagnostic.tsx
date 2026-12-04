import { createFileRoute } from "@tanstack/react-router";
import { z } from "zod";

import { LandCheckView, type LandCheckSearch } from "@/components/landcheck/LandCheckView";

const flag = z
  .union([z.literal("1"), z.literal("0"), z.literal(1), z.literal(0), z.boolean()])
  .transform((v): 0 | 1 => (v === true || v === 1 || v === "1" ? 1 : 0))
  .optional()
  .catch(undefined);

/** Same query as the Blade land check (city, area, water plan); report=1 shows the result. */
const searchSchema = z.object({
  city: z.coerce.number().int().positive().optional().catch(undefined),
  ha: z.coerce.number().min(0.1).max(1000).optional().catch(undefined),
  irrigated: flag,
  report: flag.transform((v) => (v === 1 ? (1 as const) : undefined)),
});

export const Route = createFileRoute("/diagnostic")({
  validateSearch: (search: Record<string, unknown>): LandCheckSearch => searchSchema.parse(search),
  head: () => ({
    meta: [
      { title: "Diagnostic d'un terrain — TerraScope" },
      {
        name: "description",
        content:
          "Premier tri agricole d'un terrain au Maroc : sol, relief, climat, eau, risques et vérifications à faire avant d'acheter.",
      },
      { property: "og:title", content: "Diagnostic d'un terrain — TerraScope" },
      { property: "og:type", content: "website" },
    ],
  }),
  component: LandCheckRoute,
});

function LandCheckRoute() {
  const search = Route.useSearch();
  const navigate = Route.useNavigate();
  return (
    <LandCheckView
      search={search}
      navigate={(next, replace = false) => void navigate({ search: next, replace })}
    />
  );
}
