/**
 * Number and list formatting of the land check report, identical to land-check.blade.php so both apps print
 * the same figures: French uses a decimal comma and a space as thousands separator; Arabic and Darija a
 * decimal point and a comma. `serverLocale` is the language the API actually wrote the report in
 * (Amazigh is served in French, decision D5).
 */
export function makeFormat(serverLocale: string) {
  const fr = serverLocale === "fr";
  const dec = fr ? "," : ".";
  const thousands = fr ? " " : ",";

  /** Blade `$n`: "–" for null, fixed decimals, grouped thousands. */
  const n = (v: number | null | undefined, d = 0): string => {
    if (v === null || v === undefined || !Number.isFinite(v)) return "–";
    const [int = "0", frac] = roundHalfUp(Math.abs(v), d).split(".");
    const grouped = int.replace(/\B(?=(\d{3})+(?!\d))/g, thousands);
    const isZero = /^[0.]*$/.test(int + (frac ?? ""));
    return (v < 0 && !isZero ? "-" : "") + grouped + (frac ? dec + frac : "");
  };

  /** Blade `$signed`: "+0,27" / "−6" / "0". */
  const signed = (v: number | null | undefined, d = 1): string => {
    if (v === null || v === undefined) return "–";
    return (v > 0 ? "+" : v < 0 ? "−" : "") + n(Math.abs(v), d);
  };

  /** Blade `$crops` joiner: ", " in French, "، " in Arabic and Darija. */
  const join = (items: string[]) => items.join(fr ? ", " : "، ");

  /** Hectares shown like the Blade header (0 decimals when whole, else 2 under 10 ha, else 1). */
  const hectares = (ha: number) => n(ha, Math.floor(ha) === ha ? 0 : ha < 10 ? 2 : 1);

  return { n, signed, join, hectares };
}

/**
 * Rounds a non-negative number to `d` decimals like PHP's number_format (half away from zero, on the decimal
 * value): 15.85 → "15.9", where Number.toFixed gives "15.8" because 15.85 is 15.8499… in binary.
 */
export function roundHalfUp(abs: number, d: number): string {
  const clean = Number(abs.toPrecision(15)); // drop binary noise: 15.849999999999998 → 15.85
  const shifted = Math.round(Number(`${clean}e${d}`));
  if (!Number.isFinite(shifted)) return abs.toFixed(d);
  if (d === 0) return String(shifted);
  const digits = String(shifted).padStart(d + 1, "0");
  return `${digits.slice(0, -d)}.${digits.slice(-d)}`;
}

/** Risk level from a suitability class (land-check.blade.php `$level`). */
export function levelFromClass(cls: string | null | undefined): "na" | "low" | "moderate" | "high" {
  if (!cls) return "na";
  if (cls === "S1") return "low";
  if (cls === "S2") return "moderate";
  return "high";
}

/** NDVI curves may be lists or {slot: value} objects; return [slot, value] pairs. */
export function curvePoints(
  curve: (number | null)[] | Record<string, number | null>,
): [number, number | null][] {
  return Array.isArray(curve)
    ? curve.map((v, i) => [i, v] as [number, number | null])
    : Object.entries(curve).map(([k, v]) => [Number(k), v] as [number, number | null]);
}
