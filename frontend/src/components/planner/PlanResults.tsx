import { useState } from "react";
import { Check, Pencil, Printer, Share2 } from "lucide-react";

import { Button } from "@/components/ui/button";
import { useLabels } from "@/lib/api/queries";
import type { Plan } from "@/lib/api/schemas";
import { ClimateShiftSection, RejectedSection, SourcesSection, WhyNotSection } from "./PlanDetails";
import { RotationCard } from "./RotationCard";

/** The plan as returned by GET /api/v1/plan: three rotations, the climate shift, why-not, rejected, sources. */
export function PlanResults({ plan, onEdit }: { plan: Plan; onEdit: () => void }) {
  const { label } = useLabels();
  const [shared, setShared] = useState(false);

  const last = plan.inputs.history[0];
  const lastName = !last ? label("crop_unknown") : (plan.crops[last]?.name ?? label("crop_other"));

  const share = async () => {
    const url = window.location.href;
    try {
      if (navigator.share) await navigator.share({ title: label("share_text"), url });
      else await navigator.clipboard.writeText(url);
      setShared(true);
      window.setTimeout(() => setShared(false), 2500);
    } catch {
      /* share sheet dismissed */
    }
  };

  return (
    <div className="space-y-8">
      <div className="flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
        <div>
          <h2 className="text-3xl font-light tracking-tight text-forest sm:text-4xl">
            {label("results_title")}
          </h2>
          <p className="mt-2 text-sm text-forest/60">
            {label("results_for", {
              name: plan.city.name,
              mode: label(plan.inputs.irrigated ? "irrigated" : "rainfed"),
              last: lastName,
            })}
          </p>
        </div>
        <div className="no-print flex flex-wrap gap-2">
          <Button type="button" variant="paper" className="h-10 px-4" onClick={onEdit}>
            <Pencil />
            {label("back")}
          </Button>
          <Button
            type="button"
            variant="paper"
            className="h-10 px-4"
            onClick={() => window.print()}
          >
            <Printer />
            {label("print")}
          </Button>
          <Button type="button" variant="soft" className="h-10 px-4" onClick={() => void share()}>
            {shared ? <Check /> : <Share2 />}
            {label("share")}
          </Button>
        </div>
      </div>

      <div className="grid gap-5 lg:grid-cols-3">
        {plan.rotations.map((r, i) => (
          <RotationCard
            key={r.rank}
            rotation={r}
            crops={plan.crops}
            seasons={plan.seasons}
            index={i}
          />
        ))}
      </div>

      <ClimateShiftSection climate={plan.climate} />
      <WhyNotSection whyNot={plan.why_not} />
      <RejectedSection rejected={plan.rejected} crops={plan.crops} />
      <SourcesSection caveat={plan.caveat} />
    </div>
  );
}
