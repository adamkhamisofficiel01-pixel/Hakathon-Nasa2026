import { useMemo, useState } from "react";
import { BookOpen, CloudSun, HelpCircle, ListFilter } from "lucide-react";

import { SelectField } from "@/components/agri/fields";
import { Button } from "@/components/ui/button";
import { useLabels } from "@/lib/api/queries";
import type { ClimateShift, Plan } from "@/lib/api/schemas";

function SectionTitle({ icon, children }: { icon: React.ReactNode; children: React.ReactNode }) {
  return (
    <h2 className="flex items-center gap-3 text-2xl font-light tracking-tight text-forest">
      <span className="ts-icon-tile" aria-hidden="true">
        {icon}
      </span>
      {children}
    </h2>
  );
}

/** "Your field's climate is shifting": last 10 seasons vs 1991–2020, from the plan's own climate profile. */
export function ClimateShiftSection({ climate }: { climate: Plan["climate"] }) {
  const { label } = useLabels();
  const items: [string, ClimateShift][] = [];
  for (const key of ["season_rain", "spring_heat_days", "frost_days"] as const) {
    const shift = climate[key];
    if (shift) items.push([key, shift]);
  }
  if (items.length === 0) return null;
  return (
    <section className="ts-card print-plain p-6 sm:p-8">
      <SectionTitle icon={<CloudSun className="size-5" />}>{label("shift_title")}</SectionTitle>
      <p className="mt-2 text-sm text-forest/60">{label("shift_help")}</p>
      <div className="mt-6 grid gap-4 md:grid-cols-3">
        {items.map(([key, s]) => (
          <div key={key} className="rounded-2xl border border-forest/10 p-5">
            <p className="text-sm font-semibold text-forest">{s.title}</p>
            <p className="mt-3 text-lg font-light text-forest">{s.recent}</p>
            {s.baseline && <p className="text-sm text-forest/55">{s.baseline}</p>}
            <div className="mt-4 flex flex-wrap items-center gap-2">
              <span className="font-mono text-xs text-forest/70">{s.trend}</span>
              <span className="ts-evidence" data-level={s.confidence}>
                {s.confidence_label}
              </span>
            </div>
          </div>
        ))}
      </div>
    </section>
  );
}

/** "Why not X?": the best rotation each other first crop could reach, or the rule that excludes it. */
export function WhyNotSection({ whyNot }: { whyNot: Plan["why_not"] }) {
  const { label } = useLabels();
  const entries = Object.entries(whyNot);
  if (entries.length === 0) return null;
  return (
    <section className="ts-card print-plain p-6 sm:p-8">
      <SectionTitle icon={<HelpCircle className="size-5" />}>{label("why_not_title")}</SectionTitle>
      <dl className="mt-6 grid gap-x-8 gap-y-4 md:grid-cols-2">
        {entries.map(([key, w]) => (
          <div key={key} className="border-b border-forest/[0.07] pb-4">
            <dt className="text-sm font-semibold text-forest">{w.name}</dt>
            <dd className="mt-1 text-sm leading-relaxed text-forest/65">{w.text}</dd>
          </div>
        ))}
      </dl>
    </section>
  );
}

const PAGE = 30;

/** Every rejected rotation with the rule that excludes it (transparency). */
export function RejectedSection({
  rejected,
  crops,
}: {
  rejected: Plan["rejected"];
  crops: Plan["crops"];
}) {
  const { label } = useLabels();
  const [crop, setCrop] = useState("");
  const [shown, setShown] = useState(PAGE);
  const items = useMemo(
    () => (crop ? rejected.items.filter((it) => it.s.includes(crop)) : rejected.items),
    [crop, rejected.items],
  );
  const name = (k: string) => crops[k]?.name ?? k;

  return (
    <section className="ts-card no-print p-6 sm:p-8">
      <details>
        <summary className="cursor-pointer list-none">
          <SectionTitle icon={<ListFilter className="size-5" />}>
            {label("rejected_title", { count: rejected.count })}
          </SectionTitle>
          <p className="mt-2 text-sm text-forest/60">{label("rejected_help")}</p>
        </summary>
        <div className="mt-6 max-w-xs">
          <label className="text-xs font-semibold text-forest" htmlFor="rejected-filter">
            {label("rejected_filter")}
          </label>
          <SelectField
            id="rejected-filter"
            className="mt-1.5"
            value={crop}
            onChange={(e) => {
              setCrop(e.target.value);
              setShown(PAGE);
            }}
          >
            <option value="">{label("rejected_all")}</option>
            {Object.entries(crops).map(([k, c]) => (
              <option key={k} value={k}>
                {c.name}
              </option>
            ))}
          </SelectField>
        </div>
        <ul className="mt-5 divide-y divide-forest/[0.06] text-sm">
          {items.slice(0, shown).map((it, i) => (
            <li key={`${it.s.join("-")}-${i}`} className="py-3">
              <p className="font-medium text-forest">{it.s.map(name).join(" → ")}</p>
              <p className="mt-0.5 text-forest/60">
                {it.r
                  .map((ri) => rejected.reasons[ri])
                  .filter(Boolean)
                  .join(" ")}
              </p>
            </li>
          ))}
        </ul>
        {items.length > shown && (
          <Button
            type="button"
            variant="paper"
            className="mt-4 h-10 px-5"
            onClick={() => setShown((n) => n + PAGE)}
          >
            {label("rejected_more")} ({items.length - shown})
          </Button>
        )}
      </details>
    </section>
  );
}

/** What the plan used, and the decision-aid caveat. */
export function SourcesSection({ caveat }: { caveat: string }) {
  const { label } = useLabels();
  return (
    <section className="ts-card print-plain p-6 sm:p-8">
      <SectionTitle icon={<BookOpen className="size-5" />}>{label("used_title")}</SectionTitle>
      <ul className="mt-5 space-y-3 text-sm leading-relaxed text-forest/70">
        {["used_nasa", "used_soil", "used_crops", "used_method"].map((k) => (
          <li key={k}>{label(k)}</li>
        ))}
      </ul>
      <p className="mt-6 rounded-2xl bg-gold/[0.1] p-4 text-sm leading-relaxed text-forest">
        {caveat}
      </p>
    </section>
  );
}
