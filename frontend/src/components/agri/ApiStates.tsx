import { AlertTriangle, Languages, RotateCw } from "lucide-react";

import { Notice } from "@/components/explore/controls";
import { Button } from "@/components/ui/button";
import { isApiError } from "@/lib/api/errors";
import { serverLangFallback } from "@/lib/api/config";
import { useI18n } from "@/lib/i18n";
import { cn } from "@/lib/utils";

/** The message to show for an API failure: the server's own (already localized) text when it sent one. */
export function useApiErrorText() {
  const { t } = useI18n();
  return (error: unknown): string => {
    if (!isApiError(error)) return t.agri.offline;
    switch (error.kind) {
      case "network":
        return t.agri.offline;
      case "timeout":
        return t.agri.timeout;
      case "rate-limit":
        return t.agri.rateLimited;
      case "invalid-response":
        return t.agri.invalid;
      default:
        return error.message || t.agri.offline;
    }
  };
}

/** Inline error panel with a retry button (never an endless spinner). */
export function ApiErrorPanel({
  error,
  onRetry,
  className,
}: {
  error: unknown;
  onRetry?: () => void;
  className?: string;
}) {
  const { t } = useI18n();
  const text = useApiErrorText()(error);
  return (
    <div
      role="alert"
      className={cn(
        "rounded-2xl border border-destructive/25 bg-destructive/[0.05] p-5",
        className,
      )}
    >
      <div className="flex items-start gap-3">
        <AlertTriangle aria-hidden="true" className="mt-0.5 size-5 shrink-0 text-destructive" />
        <div className="min-w-0 flex-1">
          <p className="text-sm leading-relaxed text-forest">{text}</p>
          {onRetry && (
            <Button
              type="button"
              variant="paper"
              size="sm"
              className="mt-3 h-9 px-4"
              onClick={onRetry}
            >
              <RotateCw />
              {t.agri.retry}
            </Button>
          )}
        </div>
      </div>
    </div>
  );
}

/** Amazigh (and any language the server does not write yet): say plainly that analyses are in French (D5). */
export function ServerLanguageNotice() {
  const { t, lang } = useI18n();
  if (!serverLangFallback(lang)) return null;
  return (
    <Notice icon={<Languages className="size-4" />}>
      <span lang="fr" dir="ltr">
        {t.agri.frenchNotice}
      </span>
    </Notice>
  );
}

/** Shimmering placeholder lines, reusing the Explore panel style. */
export function LoadingLines({ lines = 3, className }: { lines?: number; className?: string }) {
  const widths = ["w-11/12", "w-3/4", "w-1/2", "w-5/6", "w-2/3"];
  return (
    <div
      aria-hidden="true"
      className={cn("space-y-3 rounded-2xl border border-dashed border-primary/25 p-5", className)}
    >
      {Array.from({ length: lines }, (_, i) => (
        <span
          key={i}
          className={cn("panel-shimmer block h-2.5 rounded-full", widths[i % widths.length])}
          style={{ animationDelay: `${i * 0.18}s` }}
        />
      ))}
    </div>
  );
}
