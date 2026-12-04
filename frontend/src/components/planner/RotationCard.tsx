import { motion, useReducedMotion } from "motion/react";
import { AlertTriangle, ArrowRight, Droplets, ShieldCheck } from "lucide-react";

import { useLabels } from "@/lib/api/queries";
import type { CropInfo, Rotation } from "@/lib/api/schemas";
import { cn } from "@/lib/utils";

const EASE = [0.22, 1, 0.36, 1] as const;
const CRITERIA = ["soil", "water", "resilience", "stability"] as const;
const SCENARIOS = ["dry", "normal", "hot"] as const;

/** One recommended rotation, exactly as computed by the Laravel RotationPlanner (no client-side scoring). */
export function RotationCard({
  rotation: r,
  crops,
  seasons,
  index,
}: {
  rotation: Rotation;
  crops: Record<string, CropInfo>;
  seasons: string[];
  index: number;
}) {
  const { label } = useLabels();
  const reduce = useReducedMotion();
  const best = r.rank === 1;

  return (
    <motion.article
      initial={reduce ? false : { opacity: 0, y: 24 }}
      animate={{ opacity: 1, y: 0 }}
      transition={{ duration: 0.8, delay: 0.1 + index * 0.12, ease: EASE }}
      className={cn("ts-card print-plain flex flex-col p-6 sm:p-7", best && "is-active")}
      aria-labelledby={`rotation-${r.rank}`}
    >
      <header className="flex items-start justify-between gap-4">
        <div>
          <p className="ts-eyebrow">{label("rank", { n: r.rank })}</p>
          <p className="mt-2 flex items-baseline gap-1" id={`rotation-${r.rank}`}>
            <span className="text-5xl font-light tracking-tight text-forest tabular-nums">
              {r.score}
            </span>
            <span className="text-sm text-forest/50">{label("out_of")}</span>
            <span className="sr-only">{label("score")}</span>
          </p>
        </div>
        <span
          className="ts-evidence"
          data-level={
            r.confidence.level === "high"
              ? "strong"
              : r.confidence.level === "medium"
                ? "evidence"
                : "none"
          }
          title={r.confidence.text}
        >
          <ShieldCheck aria-hidden="true" className="size-3.5" />
          {label("confidence")} : {r.confidence.label}
        </span>
      </header>

      <ol className="mt-6 space-y-2.5">
        {r.sequence.map((key, i) => {
          const crop = crops[key];
          const water = r.water[i];
          return (
            <li key={`${key}-${i}`} className="flex items-stretch gap-3">
              <span className="w-[4.5rem] shrink-0 pt-2 font-mono text-[10px] leading-tight tracking-wide text-forest/45 uppercase">
                {label("season_label", { season: seasons[i] ?? "" })}
              </span>
              <div
                className="ts-crop-chip min-w-0 flex-1 flex-col !items-start !gap-0.5"
                data-family={crop?.color}
              >
                <span className="text-sm font-semibold">{crop?.name ?? key}</span>
                {crop?.calendar && (
                  <span className="text-[11px] text-forest/70">{crop.calendar}</span>
                )}
                {water && (
                  <span className="mt-0.5 inline-flex items-center gap-1 text-[11px] text-forest/75">
                    <Droplets aria-hidden="true" className="size-3" />
                    {water}
                  </span>
                )}
              </div>
            </li>
          );
        })}
      </ol>

      <dl className="mt-6 space-y-3">
        {CRITERIA.map((c) => (
          <div key={c}>
            <div className="flex items-baseline justify-between text-xs">
              <dt className="text-forest/70">{label(`crit_${c}`)}</dt>
              <dd className="font-mono tabular-nums text-forest">{r.criteria[c]}</dd>
            </div>
            <div className="ts-meter mt-1.5" aria-hidden="true">
              <span style={{ width: `${Math.max(0, Math.min(100, r.criteria[c]))}%` }} />
            </div>
          </div>
        ))}
      </dl>

      <div className="mt-6 grid grid-cols-3 gap-2 rounded-2xl bg-forest/[0.03] p-3 text-center">
        {SCENARIOS.map((s) => (
          <div key={s}>
            <p className="text-[11px] leading-tight text-forest/55">{label(`scn_${s}`)}</p>
            <p className="mt-1 font-mono text-lg tabular-nums text-forest">{r.scenarios[s]}</p>
          </div>
        ))}
      </div>

      <ul className="mt-6 space-y-2.5 text-sm leading-relaxed text-forest/80">
        {r.explanation.map((sentence, i) => (
          <li key={i} className="flex gap-2.5">
            <ArrowRight
              aria-hidden="true"
              className="mt-1 size-3.5 shrink-0 text-primary rtl:rotate-180"
            />
            <span>{sentence}</span>
          </li>
        ))}
      </ul>

      {r.carryover.length > 0 && (
        <div className="mt-5 rounded-2xl border border-gold/40 bg-gold/[0.08] p-4 text-sm">
          <p className="flex items-center gap-2 font-semibold text-forest">
            <AlertTriangle aria-hidden="true" className="size-4 text-gold" />
            {label("carryover_title")}
          </p>
          <ul className="mt-2 space-y-1.5 text-forest/75">
            {r.carryover.map((c, i) => (
              <li key={i}>{c}</li>
            ))}
          </ul>
        </div>
      )}

      <p className="mt-auto pt-6 text-xs leading-relaxed text-forest/55">{r.confidence.text}</p>
    </motion.article>
  );
}
