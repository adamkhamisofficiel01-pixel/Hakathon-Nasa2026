import { useState } from "react";
import { Link } from "@tanstack/react-router";
import { Droplets, FlaskConical, Sprout, Thermometer } from "lucide-react";

import { ApiErrorPanel, LoadingLines } from "@/components/agri/ApiStates";
import { CityPicker } from "@/components/agri/CityPicker";
import { MetaPending } from "@/components/agri/RequireMeta";
import { ToolPage } from "@/components/agri/ToolPage";
import { Button } from "@/components/ui/button";
import { useLabels, useTrend } from "@/lib/api/queries";
import type { IndicatorSeries, Trend, TrendSeries } from "@/lib/api/schemas";
import { formatNumber, formatSigned } from "@/lib/climate/format";
import { METRICS, type MetricKey } from "@/lib/climate/scales";
import { useDocumentTitle, useI18n } from "@/lib/i18n";
import { usePageCity } from "@/lib/location/usePageCity";
import { cn } from "@/lib/utils";
import { TrendCharts } from "./TrendCharts";
import { TrendMap } from "./TrendMap";

/** Climate Detective (GET /api/v1/trend) and the trend map (GET /api/v1/trends/map). */
export function ClimateView({
  city: urlCity,
  onCity,
}: {
  city: number | undefined;
  onCity: (id: number) => void;
}) {
  const { t } = useI18n();
  const { label, ready } = useLabels();
  useDocumentTitle(`${label("climate_title") || t.nav.climate} — TerraScope`);
  const { cityId, location } = usePageCity(urlCity, onCity);
  const city = location.data?.city;
  const trend = useTrend(cityId);
  const [metric, setMetric] = useState<MetricKey>("temperature");

  const metricData = (m: MetricKey, tr: Trend): TrendSeries | IndicatorSeries | undefined =>
    m === "temperature" || m === "precipitation" ? tr[m] : (tr.indicators?.[m] ?? undefined);

  return (
    <ToolPage
      eyebrow={t.nav.climate}
      title={label("climate_title") || t.nav.climate}
      intro={
        <>
          {label("climate_desc")} <span className="text-forest/80">{label("climate_intro")}</span>
        </>
      }
      wide
    >
      {!ready ? (
        <MetaPending />
      ) : (
        <div className="space-y-8">
          <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div className="w-full max-w-md">
              <CityPicker
                value={cityId}
                extraOption={city && !city.is_preset ? { id: city.id, name: city.name } : null}
                onChange={(c) => onCity(c.id)}
                label={label("city")}
              />
            </div>
            {cityId !== null && (
              <Button asChild variant="soft" className="h-11 px-5">
                <Link to="/planifier" search={{ city: cityId }}>
                  <Sprout />
                  {label("map_plan_here")}
                </Link>
              </Button>
            )}
          </div>

          {cityId === null ? null : trend.isError ? (
            <ApiErrorPanel error={trend.error} onRetry={() => void trend.refetch()} />
          ) : !trend.data ? (
            <div className="grid gap-5 md:grid-cols-2">
              <LoadingLines lines={4} />
              <LoadingLines lines={4} />
            </div>
          ) : (
            <TrendDetails
              trend={trend.data}
              metric={metric}
              setMetric={setMetric}
              data={metricData(metric, trend.data) ?? trend.data.temperature}
              hasMetric={(m) => metricData(m, trend.data) !== undefined}
            />
          )}

          <TrendMap selectedId={cityId} onSelect={onCity} />
        </div>
      )}
    </ToolPage>
  );
}

function Evidence({ level, children }: { level: string; children: React.ReactNode }) {
  return (
    <span className="ts-evidence" data-level={level}>
      {children}
    </span>
  );
}

function TrendDetails({
  trend,
  metric,
  setMetric,
  data,
  hasMetric,
}: {
  trend: Trend;
  metric: MetricKey;
  setMetric: (m: MetricKey) => void;
  data: TrendSeries;
  hasMetric: (m: MetricKey) => boolean;
}) {
  const { label } = useLabels();
  const { lang } = useI18n();
  const temp = trend.temperature;
  const rain = trend.precipitation;

  return (
    <div className="space-y-8">
      <p className="font-mono text-xs tracking-wide text-forest/50">
        {label("period_label")} : {trend.period.from}–{trend.period.to} · {trend.city.name}
      </p>

      <div className="grid gap-5 md:grid-cols-2">
        <HeadlineCard
          icon={<Thermometer className="size-5" />}
          title={label("trend_temp_title")}
          value={
            temp.slope_per_decade === null
              ? "–"
              : `${formatSigned(lang, temp.slope_per_decade, 2)} °C`
          }
          series={temp}
        />
        <HeadlineCard
          icon={<Droplets className="size-5" />}
          title={label("trend_rain_title")}
          value={
            rain.pct_per_decade === null ? "–" : `${formatSigned(lang, rain.pct_per_decade, 1)} %`
          }
          series={rain}
        />
      </div>

      <div className="flex flex-wrap gap-2" role="group" aria-label={label("series_title")}>
        {(Object.keys(METRICS) as MetricKey[]).filter(hasMetric).map((m) => (
          <button
            key={m}
            type="button"
            aria-pressed={metric === m}
            onClick={() => setMetric(m)}
            className={cn(
              "rounded-full border px-4 py-2 text-sm font-medium transition-colors duration-300",
              metric === m
                ? "border-primary bg-primary text-ivory"
                : "border-forest/12 text-forest/70 hover:border-primary/40 hover:text-primary",
            )}
          >
            {label(METRICS[m].tab)}
          </button>
        ))}
      </div>

      <TrendCharts metric={metric} data={data} />

      <div className="flex flex-wrap items-center gap-3 text-sm text-forest/75">
        <Evidence level={data.confidence}>{data.confidence_label}</Evidence>
        <span>{data.sentence}</span>
        {data.p_value !== null && (
          <span className="font-mono text-xs text-forest/45">
            {label("p_label")} = {formatNumber(lang, data.p_value, 4)}
          </span>
        )}
      </div>

      {trend.indicators && <FarmIndicators indicators={trend.indicators} />}

      <section className="ts-card print-plain p-6 sm:p-8">
        <h2 className="flex items-center gap-3 text-2xl font-light tracking-tight text-forest">
          <span className="ts-icon-tile" aria-hidden="true">
            <FlaskConical className="size-5" />
          </span>
          {label("method_title")}
        </h2>
        <ul className="mt-5 space-y-3 text-sm leading-relaxed text-forest/70">
          {["method_data", "method_sen", "method_mk", "method_baseline", "method_farm"].map((k) => (
            <li key={k}>{label(k)}</li>
          ))}
        </ul>
        <p className="mt-6 rounded-2xl bg-gold/[0.1] p-4 text-sm leading-relaxed text-forest">
          {trend.caveat}
        </p>
        <p className="mt-3 text-xs text-forest/50">
          {label("source")} : {trend.source}
          {trend.updated && (
            <>
              {" "}
              · {label("updated")} {trend.updated}
            </>
          )}
        </p>
      </section>
    </div>
  );
}

function HeadlineCard({
  icon,
  title,
  value,
  series,
}: {
  icon: React.ReactNode;
  title: string;
  value: string;
  series: TrendSeries;
}) {
  const { label } = useLabels();
  return (
    <article className="ts-card print-plain p-6 sm:p-7">
      <div className="flex items-start justify-between gap-4">
        <div className="flex items-center gap-3">
          <span className="ts-icon-tile" aria-hidden="true">
            {icon}
          </span>
          <h2 className="text-sm font-semibold text-forest">{title}</h2>
        </div>
        <Evidence level={series.confidence}>{series.confidence_label}</Evidence>
      </div>
      <p className="mt-5 flex items-baseline gap-2">
        <span className="text-4xl font-light tracking-tight text-forest tabular-nums" dir="ltr">
          {value}
        </span>
        <span className="text-sm text-forest/50">{label("per_decade")}</span>
      </p>
      <p className="mt-4 text-sm leading-relaxed text-forest/70">{series.sentence}</p>
    </article>
  );
}

function FarmIndicators({ indicators }: { indicators: NonNullable<Trend["indicators"]> }) {
  const { label } = useLabels();
  const { lang } = useI18n();
  const items = (["hot_days", "dry_days", "max_dry_spell"] as const)
    .map((k) => [k, indicators[k]] as const)
    .filter((x): x is readonly ["hot_days" | "dry_days" | "max_dry_spell", IndicatorSeries] =>
      Boolean(x[1]),
    );
  if (items.length === 0) return null;
  return (
    <section className="ts-card print-plain p-6 sm:p-8">
      <h2 className="text-2xl font-light tracking-tight text-forest">{label("farm_title")}</h2>
      <p className="mt-2 max-w-3xl text-sm leading-relaxed text-forest/60">{label("farm_desc")}</p>
      <div className="mt-6 grid gap-4 md:grid-cols-3">
        {items.map(([key, s]) => (
          <div key={key} className="rounded-2xl border border-forest/10 p-5">
            <p className="text-sm font-semibold text-forest">{label(`ind_${key}_title`)}</p>
            <p className="mt-3 text-lg font-light text-forest">
              {label("recent_mean", {
                from: s.recent_from,
                to: s.recent_to,
                value: formatNumber(lang, s.recent_mean, 0),
              })}
            </p>
            <p className="mt-3 text-sm leading-relaxed text-forest/65">{s.sentence}</p>
            <div className="mt-4">
              <Evidence level={s.confidence}>{s.confidence_label}</Evidence>
            </div>
          </div>
        ))}
      </div>
    </section>
  );
}
