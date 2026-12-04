import type { ReactNode } from "react";
import { useQueryClient } from "@tanstack/react-query";

import { useLabels } from "@/lib/api/queries";
import { ApiErrorPanel, LoadingLines } from "./ApiStates";

/**
 * The agricultural pages need the server's labels and constants (GET /api/v1/meta) before they can render.
 * While they load: placeholder lines. If the API cannot be reached: the error panel with a retry button,
 * never an endless loading state. Retry re-runs every failed API request of the page (labels, place, data),
 * so one click restores the page once the server is back.
 */
export function RequireMeta({ children, lines = 4 }: { children: ReactNode; lines?: number }) {
  const { ready, query } = useLabels();
  const qc = useQueryClient();
  if (ready) return <>{children}</>;
  if (query.isError)
    return (
      <ApiErrorPanel
        error={query.error}
        onRetry={() =>
          void qc.refetchQueries({
            predicate: (q) => q.queryKey[0] === "api" && q.state.status === "error",
          })
        }
      />
    );
  return <LoadingLines lines={lines} />;
}

/** The not-ready state alone (loading lines, or the error panel with a retry). */
export function MetaPending({ lines = 4 }: { lines?: number }) {
  return <RequireMeta lines={lines}>{null}</RequireMeta>;
}
