import { createFileRoute } from "@tanstack/react-router";
import { z } from "zod";

import { ClimateView } from "@/components/climate/ClimateView";

const searchSchema = z.object({
  city: z.coerce.number().int().positive().optional().catch(undefined),
});

export const Route = createFileRoute("/climat")({
  validateSearch: (search: Record<string, unknown>) => searchSchema.parse(search),
  head: () => ({
    meta: [
      { title: "Le climat de ma zone — TerraScope" },
      {
        name: "description",
        content:
          "Tendances de température et de pluie depuis 1981 (NASA POWER), pente de Sen et test de Mann-Kendall, pour 22 villes du Maroc.",
      },
      { property: "og:title", content: "Le climat de ma zone — TerraScope" },
      { property: "og:type", content: "website" },
    ],
  }),
  component: ClimateRoute,
});

function ClimateRoute() {
  const { city } = Route.useSearch();
  const navigate = Route.useNavigate();
  return (
    <ClimateView
      city={city}
      onCity={(id) => void navigate({ search: { city: id }, replace: true })}
    />
  );
}
