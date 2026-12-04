import { useId } from "react";

import { FieldRow, SelectField } from "@/components/agri/fields";
import { useLabels } from "@/lib/api/queries";
import { cn } from "@/lib/utils";
import { WEIGHT_STEP, type PlannerForm } from "./formState";
import { StepCard } from "./StepCard";

type WeightKey = "w_soil" | "w_water" | "w_stability";
const PRIORITIES: { key: WeightKey; label: string }[] = [
  { key: "w_soil", label: "prio_soil" },
  { key: "w_water", label: "prio_water" },
  { key: "w_stability", label: "prio_stability" },
];

/** Step 3: last two crops, rainfed or irrigated, and the farmer's three priorities. */
export function HistoryStep({
  form,
  setForm,
}: {
  form: PlannerForm;
  setForm: (update: (f: PlannerForm) => PlannerForm) => void;
}) {
  const { label, meta } = useLabels();
  const ids = { last: useId(), before: useId() };
  const crops = meta ? Object.entries(meta.crops) : [];

  const cropSelect = (field: "last" | "before", id: string, text: string) => (
    <FieldRow id={id} label={text}>
      <SelectField
        id={id}
        value={form[field]}
        onChange={(e) => setForm((f) => ({ ...f, [field]: e.target.value }))}
      >
        <option value="">{label("crop_unknown")}</option>
        {crops.map(([key, c]) => (
          <option key={key} value={key}>
            {c.name}
          </option>
        ))}
        <option value="other">{label("crop_other")}</option>
      </SelectField>
    </FieldRow>
  );

  return (
    <StepCard n={3} title={label("step3_title")}>
      <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        {cropSelect("last", ids.last, label("last_crop"))}
        {cropSelect("before", ids.before, label("before_crop"))}
        <fieldset className="space-y-2">
          <legend className="text-sm font-semibold tracking-tight text-forest">
            {label("water_mode")}
          </legend>
          <div
            role="radiogroup"
            className="grid h-12 grid-cols-2 gap-1 rounded-2xl border border-forest/12 bg-paper p-1"
          >
            {([false, true] as const).map((irrigated) => (
              <button
                key={String(irrigated)}
                type="button"
                role="radio"
                aria-checked={form.irrigated === irrigated}
                onClick={() => setForm((f) => ({ ...f, irrigated }))}
                className={cn(
                  "rounded-xl px-2 text-sm font-medium transition-colors duration-300",
                  form.irrigated === irrigated
                    ? "bg-primary text-ivory"
                    : "text-forest/65 hover:bg-primary/[0.08] hover:text-forest",
                )}
              >
                {label(irrigated ? "irrigated" : "rainfed")}
              </button>
            ))}
          </div>
        </fieldset>
      </div>

      <h3 className="mt-9 text-sm font-semibold tracking-tight text-forest">
        {label("priorities")}
      </h3>
      <div className="mt-4 grid gap-4 sm:grid-cols-3">
        {PRIORITIES.map((p) => (
          <div key={p.key} className="rounded-2xl border border-forest/10 p-4">
            <div className="flex items-baseline justify-between gap-3">
              <label htmlFor={`${ids.last}-${p.key}`} className="text-sm font-medium text-forest">
                {label(p.label)}
              </label>
              <output className="font-mono text-xs tabular-nums text-primary">{form[p.key]}</output>
            </div>
            <input
              id={`${ids.last}-${p.key}`}
              type="range"
              min={0}
              max={100}
              step={WEIGHT_STEP}
              value={form[p.key]}
              onChange={(e) => {
                const v = Number(e.target.value);
                setForm((f) => ({ ...f, [p.key]: v }));
              }}
              className="mt-3 w-full accent-[var(--primary)]"
            />
            <div className="mt-1 flex justify-between text-[11px] text-forest/45">
              <span>{label("prio_low")}</span>
              <span>{label("prio_high")}</span>
            </div>
          </div>
        ))}
      </div>
    </StepCard>
  );
}
