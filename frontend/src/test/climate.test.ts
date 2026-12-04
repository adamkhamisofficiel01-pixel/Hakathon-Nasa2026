import { describe, expect, it } from "vitest";

import { trendMapSchema, trendSchema } from "@/lib/api/schemas";
import { formatNumber, formatSigned } from "@/lib/climate/format";
import { DIV, diverging, MAP_SCALES, sequential, WET } from "@/lib/climate/scales";

import trendFixture from "./fixtures/api/trend.meknes.json";
import mapFixture from "./fixtures/api/trends-map.json";

const rgbOf = (hex: string) =>
  `rgb(${[1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16)).join(",")})`;

describe("climate colour scales (same as the Blade pages)", () => {
  it("diverging: −max is the first stop, +max the last, values beyond are clamped", () => {
    expect(diverging(-2, 2, DIV)).toBe(rgbOf(DIV[0]));
    expect(diverging(2, 2, DIV)).toBe(rgbOf(DIV[9]));
    expect(diverging(50, 2, DIV)).toBe(rgbOf(DIV[9]));
    expect(diverging(0, 0, WET)).toBe(rgbOf(WET[2])); // no spread: neutral middle
  });

  it("sequential map scale: 0 °C/decade is pale, ≥ 0.4 is the darkest red", () => {
    const s = MAP_SCALES.temperature;
    expect(sequential(0, s.min, s.max, s.stops)).toBe(rgbOf(s.stops[0]!));
    expect(sequential(0.6, s.min, s.max, s.stops)).toBe(rgbOf(s.stops[s.stops.length - 1]!));
  });
});

describe("climate data from the recorded API (Meknès)", () => {
  const trend = trendSchema.parse(trendFixture);

  it("the Sen's line uses the server's slope and intercept", () => {
    const t = trend.temperature;
    expect(t.slope_per_year).not.toBeNull();
    const first = t.series[0]!;
    const line = t.intercept! + t.slope_per_year! * first.year;
    expect(Number.isFinite(line)).toBe(true);
    expect(Math.abs(t.slope_per_year! * 10 - t.slope_per_decade!)).toBeLessThan(0.01);
  });

  it("has one anomaly per year of the series", () => {
    expect(trend.temperature.anomalies.map((p) => p.year)).toEqual(
      trend.temperature.series.map((p) => p.year),
    );
  });

  it("the trend map covers the 22 preset cities", () => {
    expect(trendMapSchema.parse(mapFixture).cities).toHaveLength(22);
  });
});

describe("number formatting (Latin digits in every language)", () => {
  it("formats with a real minus sign and the locale decimal separator", () => {
    expect(formatSigned("fr", 0.19, 2)).toBe("+0,19");
    expect(formatSigned("ar", -6, 0)).toBe("−6");
    expect(formatSigned("fr", 0.001, 2)).toBe("0,00");
    expect(formatNumber("ary", 12.345, 1)).toMatch(/^12[.,٫]3$/);
  });
});
