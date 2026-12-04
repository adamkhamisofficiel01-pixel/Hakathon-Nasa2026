import {
  forwardRef,
  type ReactNode,
  type SelectHTMLAttributes,
  type InputHTMLAttributes,
} from "react";

import { cn } from "@/lib/utils";

/**
 * Form controls of the agricultural tools: native elements (best on phones and in RTL), styled with the
 * Explore tokens (paper background, forest text, primary focus ring).
 */
const control =
  "h-12 w-full rounded-2xl border border-forest/12 bg-paper px-4 text-[15px] text-forest shadow-[0_1px_0_0] shadow-forest/[0.03] transition-colors focus-visible:border-primary/50 focus-visible:ring-2 focus-visible:ring-primary/25 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60";

export const SelectField = forwardRef<HTMLSelectElement, SelectHTMLAttributes<HTMLSelectElement>>(
  ({ className, children, ...props }, ref) => (
    <select
      ref={ref}
      className={cn(control, "cursor-pointer appearance-auto pe-3", className)}
      {...props}
    >
      {children}
    </select>
  ),
);
SelectField.displayName = "SelectField";

export const InputField = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement>>(
  ({ className, ...props }, ref) => (
    <input ref={ref} className={cn(control, className)} {...props} />
  ),
);
InputField.displayName = "InputField";

/** Label + control + optional hint / error, with ids wired for screen readers. */
export function FieldRow({
  id,
  label,
  hint,
  error,
  badge,
  children,
}: {
  id: string;
  label: ReactNode;
  hint?: ReactNode;
  error?: string | undefined;
  badge?: ReactNode;
  children: ReactNode;
}) {
  return (
    <div className="space-y-2">
      <div className="flex items-center justify-between gap-3">
        <label htmlFor={id} className="text-sm font-semibold tracking-tight text-forest">
          {label}
        </label>
        {badge}
      </div>
      {children}
      {hint && !error && (
        <p id={`${id}-hint`} className="text-xs leading-relaxed text-forest/55">
          {hint}
        </p>
      )}
      {error && (
        <p id={`${id}-error`} role="alert" className="text-xs font-medium text-destructive">
          {error}
        </p>
      )}
    </div>
  );
}

/** Small "where does this value come from" chip (SoilGrids / you). */
export function SourceChip({
  children,
  tone = "neutral",
}: {
  children: ReactNode;
  tone?: "neutral" | "primary";
}) {
  return <span className={cn("ts-tag", tone === "primary" && "is-primary")}>{children}</span>;
}
