import { useId, useState } from "react";
import { ChevronDown, Info } from "lucide-react";

import { FieldRow, InputField, SelectField, SourceChip } from "@/components/agri/fields";
import { Notice } from "@/components/explore/controls";
import { useLabels } from "@/lib/api/queries";
import type { Soil } from "@/lib/api/schemas";
import { cn } from "@/lib/utils";
import { PH_SLIDER, type OmClass, type PlannerForm } from "./formState";
import { StepCard } from "./StepCard";

/** Step 2: soil, pre-filled from SoilGrids (editable, each value shows where it comes from). */
export function SoilStep({
  form,
  setForm,
  soil,
}: {
  form: PlannerForm;
  setForm: (update: (f: PlannerForm) => PlannerForm) => void;
  soil: Soil | null;
}) {
  const { label, meta } = useLabels();
  const ids = { texture: useId(), ph: useId(), om: useId(), labPh: useId(), labOm: useId() };
  const [labOpen, setLabOpen] = useState(form.labPh !== "" || form.labOm !== "");
  const fmt = (v: number, d = 1) =>
    v.toLocaleString(undefined, { minimumFractionDigits: d, maximumFractionDigits: d });

  const source = (field: keyof PlannerForm["edited"], hasValue: boolean) =>
    hasValue ? (
      <SourceChip tone={soil && !form.edited[field] ? "primary" : "neutral"}>
        {label("source_of")} :{" "}
        {soil && !form.edited[field] ? label("from_soilgrids") : label("from_you")}
      </SourceChip>
    ) : null;

  return (
    <StepCard n={2} title={label("step2_title")} help={soil ? label("step2_help") : undefined}>
      {!soil && (
        <div className="mb-6">
          <Notice icon={<Info className="size-4" />}>{label("soil_none")}</Notice>
        </div>
      )}

      <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        <FieldRow
          id={ids.texture}
          label={label("texture")}
          badge={source("texture", form.texture !== "")}
        >
          <SelectField
            id={ids.texture}
            value={form.texture}
            onChange={(e) => {
              const texture = e.target.value;
              setForm((f) => ({ ...f, texture, edited: { ...f.edited, texture: true } }));
            }}
          >
            <option value="">{label("texture_pick")}</option>
            {meta?.textures.map((t) => (
              <option key={t.key} value={t.key}>
                {t.label}
              </option>
            ))}
          </SelectField>
        </FieldRow>

        <FieldRow id={ids.ph} label={label("ph")} badge={source("ph", form.phKnown)}>
          <div className="flex h-12 items-center gap-4 rounded-2xl border border-forest/12 bg-paper px-4">
            <input
              id={ids.ph}
              type="range"
              min={PH_SLIDER.min}
              max={PH_SLIDER.max}
              step={PH_SLIDER.step}
              value={form.ph}
              disabled={!form.phKnown || form.labPh !== ""}
              onChange={(e) => {
                const ph = Number(e.target.value);
                setForm((f) => ({ ...f, ph, edited: { ...f.edited, ph: true } }));
              }}
              className="min-w-0 flex-1 accent-[var(--primary)] disabled:opacity-40"
            />
            <output
              htmlFor={ids.ph}
              className="w-10 text-end font-mono text-sm tabular-nums text-forest"
            >
              {form.phKnown ? fmt(form.ph) : "–"}
            </output>
          </div>
          <label className="mt-2 flex cursor-pointer items-center gap-2 text-xs text-forest/65">
            <input
              type="checkbox"
              checked={!form.phKnown}
              onChange={(e) => {
                const unknown = e.target.checked;
                setForm((f) => ({ ...f, phKnown: !unknown, edited: { ...f.edited, ph: true } }));
              }}
              className="size-4 accent-[var(--primary)]"
            />
            {label("ph_unknown")}
          </label>
        </FieldRow>

        <fieldset className="space-y-2">
          <div className="flex items-center justify-between gap-3">
            <legend className="text-sm font-semibold tracking-tight text-forest">
              {label("organic_matter")}
            </legend>
            {source("om", form.om !== "")}
          </div>
          <div
            role="radiogroup"
            className="grid h-12 grid-cols-3 gap-1 rounded-2xl border border-forest/12 bg-paper p-1"
          >
            {meta?.organic_matter.classes.map((c) => (
              <button
                key={c.key}
                type="button"
                role="radio"
                aria-checked={form.om === c.key}
                onClick={() =>
                  setForm((f) => ({
                    ...f,
                    om: c.key as OmClass,
                    edited: { ...f.edited, om: true },
                  }))
                }
                className={cn(
                  "rounded-xl text-sm font-medium transition-colors duration-300",
                  form.om === c.key
                    ? "bg-primary text-ivory"
                    : "text-forest/65 hover:bg-primary/[0.08] hover:text-forest",
                )}
              >
                {c.label}
              </button>
            ))}
          </div>
        </fieldset>
      </div>

      <div className="mt-6 rounded-2xl border border-forest/10">
        <button
          type="button"
          aria-expanded={labOpen}
          onClick={() => setLabOpen((v) => !v)}
          className="flex w-full items-center justify-between gap-3 px-5 py-4 text-start text-sm font-semibold text-forest"
        >
          {label("soil_test")}
          <ChevronDown
            aria-hidden="true"
            className={cn("size-4 text-forest/50 transition-transform", labOpen && "rotate-180")}
          />
        </button>
        {labOpen && (
          <div className="grid gap-5 px-5 pb-5 sm:grid-cols-2">
            <p className="text-xs text-forest/55 sm:col-span-2">{label("soil_test_help")}</p>
            <FieldRow id={ids.labPh} label={label("lab_ph")}>
              <InputField
                id={ids.labPh}
                type="number"
                inputMode="decimal"
                min={meta?.ph.min ?? 3}
                max={meta?.ph.max ?? 11}
                step={0.1}
                value={form.labPh}
                onChange={(e) => {
                  const labPh = e.target.value;
                  setForm((f) => ({
                    ...f,
                    labPh,
                    phKnown: labPh !== "" ? true : f.phKnown,
                    edited: { ...f.edited, ph: true },
                  }));
                }}
              />
            </FieldRow>
            <FieldRow id={ids.labOm} label={label("lab_om")}>
              <InputField
                id={ids.labOm}
                type="number"
                inputMode="decimal"
                min={meta?.om_pct.min ?? 0}
                max={meta?.om_pct.max ?? 20}
                step={0.1}
                value={form.labOm}
                onChange={(e) => {
                  const labOm = e.target.value;
                  setForm((f) => ({ ...f, labOm }));
                }}
              />
            </FieldRow>
          </div>
        )}
      </div>

      {soil && (
        <p className="mt-5 text-xs leading-relaxed text-forest/50">
          {label("soilgrids_credit")}
          {soil.sample.lat !== null && soil.sample.lon !== null && (
            <>
              {" "}
              ·{" "}
              {label("soilgrids_sample", {
                lat: fmt(soil.sample.lat, 2),
                lon: fmt(soil.sample.lon, 2),
              })}
            </>
          )}
        </p>
      )}
    </StepCard>
  );
}
