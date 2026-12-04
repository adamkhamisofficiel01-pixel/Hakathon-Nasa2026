import type { z } from "zod";

import type { Lang } from "@/lib/i18n/languages";
import { API_BASE_URL, API_PREFIX, DEFAULT_TIMEOUT_MS } from "./config";
import { ApiError, kindForStatus } from "./errors";

export type QueryValue = string | number | boolean | null | undefined;
export type QueryParams = Record<string, QueryValue>;

export interface RequestOptions {
  lang: Lang;
  signal?: AbortSignal | undefined;
  timeoutMs?: number;
}

/** Query string without empty values; booleans as 1/0 (Laravel's boolean rule). Keys are kept in insertion order. */
export function toQueryString(params: QueryParams): string {
  const q = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value === null || value === undefined || value === "") continue;
    q.set(key, typeof value === "boolean" ? (value ? "1" : "0") : String(value));
  }
  return q.toString();
}

export function apiUrl(path: string, params: QueryParams = {}): string {
  const qs = toQueryString(params);
  return `${API_BASE_URL}${API_PREFIX}${path}${qs ? `?${qs}` : ""}`;
}

/** One AbortSignal that fires on the caller's signal or after the timeout. */
function withTimeout(signal: AbortSignal | undefined, ms: number) {
  const controller = new AbortController();
  let timedOut = false;
  const timer = setTimeout(() => {
    timedOut = true;
    controller.abort();
  }, ms);
  const onAbort = () => controller.abort();
  if (signal) {
    if (signal.aborted) controller.abort();
    else signal.addEventListener("abort", onAbort, { once: true });
  }
  return {
    signal: controller.signal,
    timedOut: () => timedOut,
    done: () => {
      clearTimeout(timer);
      signal?.removeEventListener("abort", onAbort);
    },
  };
}

async function request<S extends z.ZodTypeAny>(
  method: "GET" | "POST",
  path: string,
  schema: S,
  opts: RequestOptions & { params?: QueryParams; body?: unknown },
): Promise<z.infer<S>> {
  const url = apiUrl(path, { ...opts.params, lang: opts.lang });
  const t = withTimeout(opts.signal, opts.timeoutMs ?? DEFAULT_TIMEOUT_MS);

  let res: Response;
  try {
    res = await fetch(url, {
      method,
      signal: t.signal,
      headers: {
        Accept: "application/json",
        ...(opts.body === undefined ? {} : { "Content-Type": "application/json" }),
      },
      ...(opts.body === undefined ? {} : { body: JSON.stringify(opts.body) }),
    });
  } catch (cause) {
    t.done();
    if (t.timedOut()) throw new ApiError("timeout", "timeout", { cause });
    if (opts.signal?.aborted) throw cause; // cancelled by the caller (React Query): not an error to show
    throw new ApiError("network", "network", { cause });
  }
  t.done();

  let json: unknown = null;
  try {
    json = await res.json();
  } catch {
    json = null;
  }

  if (!res.ok) {
    const body = (json ?? {}) as { message?: unknown; errors?: unknown };
    const retry = Number(res.headers.get("Retry-After"));
    throw new ApiError(
      kindForStatus(res.status),
      typeof body.message === "string" ? body.message : `HTTP ${res.status}`,
      {
        status: res.status,
        fieldErrors: isFieldErrors(body.errors) ? body.errors : {},
        retryAfter: Number.isFinite(retry) && retry > 0 ? retry : null,
      },
    );
  }

  const parsed = schema.safeParse(json);
  if (!parsed.success) {
    console.error(`[api] ${method} ${path}: unexpected response`, parsed.error.issues.slice(0, 5));
    throw new ApiError("invalid-response", "invalid-response", {
      status: res.status,
      cause: parsed.error,
    });
  }
  return parsed.data;
}

function isFieldErrors(v: unknown): v is Record<string, string[]> {
  return (
    typeof v === "object" &&
    v !== null &&
    Object.values(v).every((x) => Array.isArray(x) && x.every((m) => typeof m === "string"))
  );
}

export function apiGet<S extends z.ZodTypeAny>(
  path: string,
  schema: S,
  opts: RequestOptions & { params?: QueryParams },
) {
  return request("GET", path, schema, opts);
}

export function apiPost<S extends z.ZodTypeAny>(
  path: string,
  schema: S,
  opts: RequestOptions & { body: unknown },
) {
  return request("POST", path, schema, opts);
}
