import type { ReactNode } from "react";
import { motion, useReducedMotion } from "motion/react";

import { SiteFooter } from "@/components/site/SiteFooter";
import { SiteNav } from "@/components/site/SiteNav";
import { ServerLanguageNotice } from "./ApiStates";

const EASE = [0.22, 1, 0.36, 1] as const;

/** Same rise-in as the Explore page. */
export function useRise() {
  const reduce = useReducedMotion();
  return (delay: number) =>
    reduce
      ? { initial: false as const }
      : {
          initial: { opacity: 0, y: 18 },
          animate: { opacity: 1, y: 0 },
          transition: { duration: 1, delay, ease: EASE },
        };
}

/**
 * Page frame of the agricultural tools, in the Explore "paper" style: light nav, mono eyebrow,
 * light headline with a green accent, intro, then the tool itself.
 */
export function ToolPage({
  eyebrow,
  title,
  accent,
  intro,
  children,
  wide = false,
  nav,
}: {
  eyebrow: string;
  title: string;
  /** Optional last words of the title, shown in the accent colour. */
  accent?: string;
  intro?: ReactNode;
  children: ReactNode;
  wide?: boolean;
  /** Optional breadcrumbs / path switch above the title (entrepreneur tools). */
  nav?: ReactNode;
}) {
  const rise = useRise();
  return (
    <div className="min-h-svh bg-paper text-forest">
      <SiteNav tone="light" />
      <main
        className={`mx-auto px-4 pt-28 pb-16 sm:px-8 sm:pt-32 lg:pb-24 ${wide ? "max-w-7xl" : "max-w-6xl"}`}
      >
        {nav && <motion.div {...rise(0.05)}>{nav}</motion.div>}
        <header className="max-w-3xl">
          <motion.p
            {...rise(0.15)}
            className="mb-6 inline-flex items-center gap-3 font-mono text-[11px] tracking-[0.35em] text-primary uppercase sm:text-xs"
          >
            <span className="h-px w-8 bg-primary/50" />
            {eyebrow}
          </motion.p>
          <motion.h1
            {...rise(0.25)}
            className="text-4xl leading-[1.05] font-light tracking-[-0.035em] text-forest sm:text-5xl lg:text-6xl"
          >
            {title} {accent && <span className="font-medium text-primary">{accent}</span>}
          </motion.h1>
          {intro && (
            <motion.div
              {...rise(0.4)}
              className="mt-6 max-w-2xl text-base leading-relaxed text-forest/65 sm:text-lg"
            >
              {intro}
            </motion.div>
          )}
          <motion.div {...rise(0.5)} className="mt-6 empty:hidden">
            <ServerLanguageNotice />
          </motion.div>
        </header>
        <div className="mt-10 sm:mt-14">{children}</div>
      </main>
      <SiteFooter />
    </div>
  );
}
