/**
 * Data colour scales of the climate views, identical to the Laravel Blade pages
 * (terra-scope-backend/public/css/app.css, ColorBrewer RdBu and BrBG). They encode meaning
 * (warmer / cooler, wetter / drier) and are reserved for data, never used as decoration.
 */
export const DIV = [
  "#08306B",
  "#2166AC",
  "#4393C3",
  "#92C5DE",
  "#D1E5F0",
  "#FDDBC7",
  "#F4A582",
  "#D6604D",
  "#B2182B",
  "#67001F",
] as const; // blue (cooler) → red (warmer)
export const WET = ["#8C510A", "#D8B365", "#F5F5F5", "#5AB4AC", "#01665E"] as const; // brown (drier) → green (wetter)
export const DRY = [...WET].reverse(); // more dry days = brown

const rgb = (h: string) =>
  [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16)) as [number, number, number];

function mix(stops: readonly string[], pos: number) {
  const i = Math.min(Math.floor(pos), stops.length - 2);
  const a = rgb(stops[i]!);
  const b = rgb(stops[i + 1]!);
  return `rgb(${a.map((v, k) => Math.round(v + (b[k]! - v) * (pos - i))).join(",")})`;
}

/** −maxAbs → first stop, 0 → middle, +maxAbs → last stop (anomaly stripes). */
export function diverging(value: number, maxAbs: number, stops: readonly string[]) {
  const t = maxAbs ? Math.max(-1, Math.min(1, value / maxAbs)) : 0;
  return mix(stops, ((t + 1) / 2) * (stops.length - 1));
}

/** min → first stop, max → last stop, clamped (trend map). */
export function sequential(value: number, min: number, max: number, stops: readonly string[]) {
  const t = Math.max(0, Math.min(1, (value - min) / (max - min)));
  return mix(stops, t * (stops.length - 1));
}

export type MetricKey = "temperature" | "precipitation" | "hot_days" | "dry_days" | "max_dry_spell";

/** One entry per chart metric (keys match the API). Labels are /meta label keys. */
export const METRICS: Record<
  MetricKey,
  {
    scale: readonly string[];
    digits: number;
    unitKey: string | null;
    unit?: string;
    title: string;
    note: string;
    tab: string;
    line: string;
  }
> = {
  temperature: {
    scale: DIV,
    digits: 2,
    unitKey: null,
    unit: "°C",
    title: "unit_temp_year",
    note: "anomaly_note_temp",
    tab: "tab_temp",
    line: "#B2182B",
  },
  precipitation: {
    scale: WET,
    digits: 0,
    unitKey: "unit_mm",
    title: "unit_rain_year",
    note: "anomaly_note_rain",
    tab: "tab_rain",
    line: "#01665E",
  },
  hot_days: {
    scale: DIV,
    digits: 0,
    unitKey: "unit_days",
    title: "unit_hot_year",
    note: "anomaly_note_hot",
    tab: "tab_hot",
    line: "#D6604D",
  },
  dry_days: {
    scale: DRY,
    digits: 0,
    unitKey: "unit_days",
    title: "unit_dry_year",
    note: "anomaly_note_dry",
    tab: "tab_dry",
    line: "#8C510A",
  },
  max_dry_spell: {
    scale: DRY,
    digits: 0,
    unitKey: "unit_days",
    title: "unit_spell_year",
    note: "anomaly_note_spell",
    tab: "tab_spell",
    line: "#8C510A",
  },
};

/** Trend map scales (same ranges as the Blade map): °C per decade and % per decade. */
export const MAP_SCALES = {
  temperature: { min: 0, max: 0.4, stops: DIV.slice(5), unit: "°C", digits: 2 },
  precipitation: { min: -10, max: 10, stops: WET, unit: "%", digits: 1 },
} as const;
