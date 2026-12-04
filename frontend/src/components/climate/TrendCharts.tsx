import { useMemo } from "react";
import {
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  ComposedChart,
  Legend,
  Line,
  ReferenceLine,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from "recharts";

import { useLabels } from "@/lib/api/queries";
import type { TrendSeries } from "@/lib/api/schemas";
import { formatNumber, formatSigned } from "@/lib/climate/format";
import { diverging, METRICS, type MetricKey } from "@/lib/climate/scales";
import { useI18n } from "@/lib/i18n";

const AXIS = { fontSize: 11, fill: "oklch(0.22 0.045 160 / 0.55)" };
const GRID = "oklch(0.22 0.045 160 / 0.08)";
const INK = "oklch(0.22 0.045 160)";

/**
 * Anomaly stripes and the annual series of one metric, drawn from GET /api/v1/trend.
 * The trend line is the server's Sen's slope (intercept + slope_per_year × year); the dashed line is the
 * 1991–2020 normal. Nothing is recomputed here. Right-to-left languages mirror the time axis.
 */
export function TrendCharts({ metric, data }: { metric: MetricKey; data: TrendSeries }) {
  const { label } = useLabels();
  const { lang, dir } = useI18n();
  const rtl = dir === "rtl";
  const cfg = METRICS[metric];
  const unit = cfg.unit ?? (cfg.unitKey ? label(cfg.unitKey) : "");

  const anomalies = useMemo(() => {
    const maxAbs = Math.max(...data.anomalies.map((p) => Math.abs(p.value)), 0);
    return data.anomalies.map((p) => ({ ...p, color: diverging(p.value, maxAbs, cfg.scale) }));
  }, [data.anomalies, cfg.scale]);

  const series = useMemo(
    () =>
      data.series.map((p) => ({
        year: p.year,
        value: p.value,
        trend:
          data.slope_per_year !== null && data.intercept !== null
            ? data.intercept + data.slope_per_year * p.year
            : null,
      })),
    [data],
  );

  const fmt = (v: number) => formatNumber(lang, v, cfg.digits);

  return (
    <div className="grid gap-6 xl:grid-cols-2">
      <figure className="ts-card print-plain p-5 sm:p-6">
        <figcaption className="text-sm font-semibold text-forest">
          {label("anomaly_title")}
        </figcaption>
        <div className="mt-4 h-64" dir="ltr">
          <ResponsiveContainer width="100%" height="100%">
            <BarChart
              data={anomalies}
              barCategoryGap={0}
              margin={{ top: 4, right: 4, bottom: 0, left: 0 }}
            >
              <CartesianGrid vertical={false} stroke={GRID} />
              <XAxis
                dataKey="year"
                reversed={rtl}
                tick={AXIS}
                tickLine={false}
                axisLine={false}
                minTickGap={24}
              />
              <YAxis
                orientation={rtl ? "right" : "left"}
                tick={AXIS}
                tickLine={false}
                axisLine={false}
                width={44}
                tickFormatter={fmt}
              />
              <ReferenceLine y={0} stroke={INK} strokeOpacity={0.35} />
              <Tooltip
                cursor={{ fill: "oklch(0.22 0.045 160 / 0.05)" }}
                formatter={(v: number) => [`${formatSigned(lang, v, cfg.digits)} ${unit}`, ""]}
                separator=""
              />
              <Bar dataKey="value" isAnimationActive={false}>
                {anomalies.map((p) => (
                  <Cell key={p.year} fill={p.color} />
                ))}
              </Bar>
            </BarChart>
          </ResponsiveContainer>
        </div>
        <p className="mt-3 text-xs leading-relaxed text-forest/55">{label(cfg.note)}</p>
      </figure>

      <figure className="ts-card print-plain p-5 sm:p-6">
        <figcaption className="text-sm font-semibold text-forest">{label(cfg.title)}</figcaption>
        <div className="mt-4 h-64" dir="ltr">
          <ResponsiveContainer width="100%" height="100%">
            <ComposedChart data={series} margin={{ top: 4, right: 4, bottom: 0, left: 0 }}>
              <CartesianGrid vertical={false} stroke={GRID} />
              <XAxis
                dataKey="year"
                reversed={rtl}
                tick={AXIS}
                tickLine={false}
                axisLine={false}
                minTickGap={24}
              />
              <YAxis
                orientation={rtl ? "right" : "left"}
                tick={AXIS}
                tickLine={false}
                axisLine={false}
                width={44}
                domain={["auto", "auto"]}
                tickFormatter={fmt}
              />
              <Tooltip formatter={(v: number) => `${fmt(v)} ${unit}`} />
              <Legend wrapperStyle={{ fontSize: 12 }} />
              {data.baseline_mean !== null && (
                <ReferenceLine
                  y={data.baseline_mean}
                  stroke={INK}
                  strokeOpacity={0.45}
                  strokeDasharray="6 5"
                />
              )}
              <Line
                name={label("legend_annual")}
                dataKey="value"
                stroke={cfg.line}
                strokeWidth={1.5}
                dot={{ r: 2 }}
                isAnimationActive={false}
              />
              <Line
                name={label("legend_trend")}
                dataKey="trend"
                stroke={INK}
                strokeWidth={3}
                dot={false}
                isAnimationActive={false}
              />
            </ComposedChart>
          </ResponsiveContainer>
        </div>
        {data.baseline_mean !== null && (
          <p className="mt-3 flex items-center gap-2 text-xs text-forest/55">
            <span
              aria-hidden="true"
              className="inline-block w-6 border-t-2 border-dashed border-forest/45"
            />
            {label("legend_baseline")} : {fmt(data.baseline_mean)} {unit}
          </p>
        )}
      </figure>
    </div>
  );
}
