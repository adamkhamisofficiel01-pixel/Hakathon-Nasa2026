import { createFileRoute } from "@tanstack/react-router";

import { PlannerView } from "@/components/planner/PlannerView";
import { validatePlannerSearch } from "@/lib/api/planSearch";

export const Route = createFileRoute("/planifier")({
  validateSearch: validatePlannerSearch,
  head: () => ({
    meta: [
      { title: "Planificateur de rotation — TerraScope" },
      {
        name: "description",
        content:
          "Trois rotations de cultures expliquées pour votre parcelle, à partir de 45 ans de données NASA et de la carte des sols SoilGrids.",
      },
      { property: "og:title", content: "Planificateur de rotation — TerraScope" },
      { property: "og:type", content: "website" },
    ],
  }),
  component: PlannerRoute,
});

function PlannerRoute() {
  const search = Route.useSearch();
  const navigate = Route.useNavigate();
  return (
    <PlannerView
      search={search}
      navigate={(next, replace = false) => void navigate({ search: next, replace })}
    />
  );
}
