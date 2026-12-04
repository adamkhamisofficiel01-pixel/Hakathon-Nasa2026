import type { ReactNode } from "react";

import { useLabels } from "@/lib/api/queries";
import { useI18n } from "@/lib/i18n";

/** One planner step: numbered card in the Explore card style. */
export function StepCard({
  n,
  title,
  help,
  total,
  children,
}: {
  n: number;
  /** Number of steps when it is not the planner's three (the server label says "of 3"). */
  total?: number | undefined;
  title: string;
  help?: ReactNode;
  children: ReactNode;
}) {
  const { label } = useLabels();
  const { t } = useI18n();
  return (
    <section aria-labelledby={`step-${n}-title`} className="ts-card p-6 sm:p-8">
      <div className="flex items-start gap-4">
        <span
          aria-hidden="true"
          className="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 font-mono text-sm font-medium text-primary"
        >
          {n}
        </span>
        <div className="min-w-0 flex-1">
          <p className="ts-eyebrow">{total ? t.invest.stepOf(n, total) : label("step", { n })}</p>
          <h2
            id={`step-${n}-title`}
            className="mt-1.5 text-2xl font-light tracking-tight text-forest"
          >
            {title}
          </h2>
          {help && <p className="mt-2 max-w-2xl text-sm leading-relaxed text-forest/60">{help}</p>}
        </div>
      </div>
      <div className="mt-7">{children}</div>
    </section>
  );
}
