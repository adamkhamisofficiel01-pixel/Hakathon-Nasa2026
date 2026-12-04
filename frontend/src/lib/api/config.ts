import type { Lang } from "@/lib/i18n/languages";

/**
 * Base URL of the TERRA SCOPE Laravel API (no trailing slash).
 * Single-folder setup: Laravel serves both the API and this interface, so the default is the SAME ORIGIN
 * (empty string → requests go to /api/v1/...). In `npm run dev`, Vite proxies /api to Laravel.
 * Set VITE_API_URL only to point the interface at an API on another domain (then add the origin to
 * CORS_ALLOWED_ORIGINS in the Laravel .env). Vitest keeps the historical local default.
 */
export const API_BASE_URL =
  (import.meta.env["VITE_API_URL"] as string | undefined)?.replace(/\/+$/, "") ||
  (import.meta.env.MODE === "test" ? "http://127.0.0.1:8000" : "");

export const API_PREFIX = "/api/v1";

/** Default request timeout. Creating a new field can download 40 years of NASA data: see FIELD_TIMEOUT_MS. */
export const DEFAULT_TIMEOUT_MS = 30_000;
/** POST /field may chain three downloads of up to 20 s each on the server (it allows itself 90 s). */
export const FIELD_TIMEOUT_MS = 100_000;

/** Languages the backend writes its own sentences in. Others are served in French (decision D5). */
export const SERVER_LANGS = ["fr", "ar", "ary"] as const;

export function serverLangFallback(lang: Lang): boolean {
  return !(SERVER_LANGS as readonly string[]).includes(lang);
}
