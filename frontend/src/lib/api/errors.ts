/** Kinds of API failure the UI reacts to differently. */
export type ApiErrorKind =
  | "validation" // 422: field errors to show next to the inputs
  | "rate-limit" // 429: ask to wait
  | "upstream" // 502: NASA / SoilGrids unreachable (server-side)
  | "not-found"
  | "server" // other 5xx
  | "network" // no response (offline, CORS, server down)
  | "timeout"
  | "invalid-response"; // the JSON did not match the expected contract

/**
 * Error raised by the API client. `message` is already localized when it comes from the server
 * (Laravel translates validation and upstream messages), so it can be shown as is.
 */
export class ApiError extends Error {
  readonly kind: ApiErrorKind;
  readonly status: number | null;
  readonly fieldErrors: Record<string, string[]>;
  readonly retryAfter: number | null;

  constructor(
    kind: ApiErrorKind,
    message: string,
    opts: {
      status?: number | null;
      fieldErrors?: Record<string, string[]>;
      retryAfter?: number | null;
      cause?: unknown;
    } = {},
  ) {
    super(message, opts.cause === undefined ? undefined : { cause: opts.cause });
    this.name = "ApiError";
    this.kind = kind;
    this.status = opts.status ?? null;
    this.fieldErrors = opts.fieldErrors ?? {};
    this.retryAfter = opts.retryAfter ?? null;
  }

  /** True when retrying the same request later may succeed. */
  get retryable() {
    return (
      this.kind === "upstream" ||
      this.kind === "network" ||
      this.kind === "timeout" ||
      this.kind === "rate-limit"
    );
  }
}

export function kindForStatus(status: number): ApiErrorKind {
  if (status === 422) return "validation";
  if (status === 429) return "rate-limit";
  if (status === 404) return "not-found";
  if (status === 502 || status === 503 || status === 504) return "upstream";
  return "server";
}

export function isApiError(e: unknown): e is ApiError {
  return e instanceof ApiError;
}
