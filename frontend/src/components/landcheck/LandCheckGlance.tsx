import type { ReactNode } from "react";

import { useLabels } from "@/lib/api/queries";
import type { LandCheck } from "@/lib/api/schemas";
import { useI18n } from "@/lib/i18n";
import { cn } from "@/lib/utils";
import type { makeFormat } from "./format";

/** Suitability class: neutral badge, as in the Blade report (classes are not coloured good/bad). */
export function ClassBadge({ cls, big = false }: { cls: string; big?: boolean }) {
  return (
    <span
      className={cn(
        "lc-class inline-flex items-center justify-center rounded-xl font-mono font-medium text-forest",
        big ? "size-16 text-2xl" : "h-6 min-w-8 px-1.5 text-xs",
      )}
      data-class={cls}
    >
      {cls}
    </span>
  );
}

const CLASSES = ["S1", "S2", "S3", "N"] as const;

/**
 * Reading aids above the land check report for investors who are not agronomists: the key figures at a
 * glance, what S1–N mean (FAO 1976) and an index of the sections. Figures and names come from the same
 * report and server labels as the sections below; nothing is computed here.
 */
export function LandCheckGlance({
  data,
  f,
  sections,
}: {
  data: LandCheck;
  f: ReturnType<typeof makeFormat>;
  sections: string[];
}) {
  const { t } = useI18n();
  const iv = t.invest;
  const { label: L, meta } = useLabels();
  const r = data.report;
  const crop = r.summary.crop ? (meta?.crops[r.summary.crop]?.name ?? r.summary.crop) : null;
  const dr = r.water.drought;

  return (
    <div className="space-y-4">
      <section aria-labelledby="lc-glance-title" className="ts-card print-plain p-6 sm:p-8">
        <h2 id="lc-glance-title" className="ts-section-title">
          {iv.glanceTitle}
        </h2>
        <dl className="mt-5 grid grid-cols-2 gap-3 md:grid-cols-3">
          <Tile label={iv.glanceArea}>
            <bdi dir="ltr">{f.hectares(r.hectares)}</bdi> {L("lc_ha")}
          </Tile>
          <Tile label={iv.glanceClass} sub={crop}>
            {r.summary.class ? <ClassBadge cls={r.summary.class} /> : "–"}
          </Tile>
          <Tile label={iv.glanceLimiting} text>
            {r.summary.limiting ? L(`lc_f_${r.summary.limiting}`) : L("lc_lim_none")}
          </Tile>
          <Tile label={iv.glanceConfidence} text>
            {L(`lc_conf_${r.summary.confidence.level}`)}
          </Tile>
          <Tile label={iv.glanceSlope}>
            <bdi dir="ltr">{r.terrain ? `${f.n(r.terrain.slope_pct, 1)} %` : "–"}</bdi>
          </Tile>
          <Tile label={iv.glanceDrought} sub={dr ? `${dr.recent_from}–${dr.recent_to}` : null}>
            <bdi dir="ltr">{dr ? `${f.n(dr.recent_pct)} %` : "–"}</bdi>
          </Tile>
        </dl>

        <h3 className="mt-7 text-sm font-semibold text-forest">{iv.legendTitle}</h3>
        <ul className="mt-3 grid gap-2.5 sm:grid-cols-2">
          {CLASSES.map((c) => (
            <li key={c} className="flex items-start gap-3 text-sm leading-relaxed text-forest/75">
              <ClassBadge cls={c} />
              {iv.classes[c]}
            </li>
          ))}
        </ul>
      </section>

      <nav aria-label={iv.sectionsNav} className="no-print">
        <ol className="flex flex-wrap gap-1.5">
          {sections.map((title, i) => (
            <li key={title}>
              <a
                href={`#lc-sec-${i + 1}`}
                className="inline-flex h-8 items-center gap-1.5 rounded-full border border-forest/12 px-3 text-xs text-forest/70 transition-colors hover:border-primary/40 hover:text-forest"
              >
                <span className="font-mono text-[10px] text-primary">
                  {String(i + 1).padStart(2, "0")}
                </span>
                {title}
              </a>
            </li>
          ))}
        </ol>
      </nav>
    </div>
  );
}

function Tile({
  label,
  sub,
  text = false,
  children,
}: {
  label: string;
  sub?: string | null;
  text?: boolean;
  children: ReactNode;
}) {
  return (
    <div className="flex flex-col rounded-2xl border border-forest/10 p-4">
      <dt className="text-xs font-semibold text-forest/60">{label}</dt>
      <dd className={cn("mt-auto pt-3", text ? "text-base font-medium text-forest" : "ts-metric")}>
        {children}
        {sub && <span className="mt-1 block text-xs font-normal text-forest/50">{sub}</span>}
      </dd>
    </div>
  );
}
