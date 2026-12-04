import { LANG_INFO, type Lang } from "@/lib/i18n/languages";

/** Locale number (Latin digits in every language, as the rest of the app). */
export function formatNumber(lang: Lang, value: number, digits: number) {
  return new Intl.NumberFormat(LANG_INFO[lang].locale, {
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
  }).format(value);
}

/** "+0.19" / "−6" with a real minus sign. */
export function formatSigned(lang: Lang, value: number, digits: number) {
  const rounded = Number(value.toFixed(digits));
  const sign = rounded > 0 ? "+" : rounded < 0 ? "−" : "";
  return sign + formatNumber(lang, Math.abs(value), digits);
}
