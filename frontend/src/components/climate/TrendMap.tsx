import { useEffect, useRef, useState } from "react";
import type * as Leaflet from "leaflet";

import { ApiErrorPanel, LoadingLines } from "@/components/agri/ApiStates";
import { useLabels, useTrendsMap } from "@/lib/api/queries";
import type { TrendMapCity } from "@/lib/api/schemas";
import { formatSigned } from "@/lib/climate/format";
import { MAP_SCALES, sequential } from "@/lib/climate/scales";
import { useI18n } from "@/lib/i18n";
import { loadBoundaries, MOROCCO_BOUNDS } from "@/lib/terrascope/morocco";
import { cn } from "@/lib/utils";

type MapMetric = keyof typeof MAP_SCALES;
const NO_DATA = "oklch(0.91 0.006 100)";
const INK = "oklch(0.22 0.045 160)";

const esc = (s: string) =>
  s.replace(
    /[&<>"']/g,
    (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!,
  );

function value(c: TrendMapCity, m: MapMetric): number | null {
  if (m === "temperature") return c.temperature?.slope_per_decade ?? null;
  return c.precipitation?.pct_per_decade ?? null;
}

/**
 * "Where is the climate changing fastest?" — GET /api/v1/trends/map (database only, cached by the server).
 * One circle per preset city; pale dashed circles = no clear trend (p ≥ 0.05), as on the Blade map.
 */
export function TrendMap({
  selectedId,
  onSelect,
}: {
  selectedId: number | null;
  onSelect: (id: number) => void;
}) {
  const { label } = useLabels();
  const { lang } = useI18n();
  const map = useTrendsMap();
  const [metric, setMetric] = useState<MapMetric>("temperature");
  const containerRef = useRef<HTMLDivElement>(null);
  const mapRef = useRef<Leaflet.Map | null>(null);
  const layerRef = useRef<Leaflet.LayerGroup | null>(null);
  const LRef = useRef<typeof Leaflet | null>(null);
  const onSelectRef = useRef(onSelect);
  onSelectRef.current = onSelect;
  const [ready, setReady] = useState(false);

  useEffect(() => {
    let cancelled = false;
    let observer: ResizeObserver | undefined;
    import("leaflet").then(({ default: L }) => {
      const el = containerRef.current;
      if (cancelled || !el) return;
      const m = L.map(el, { zoomControl: false, scrollWheelZoom: false, minZoom: 4, maxZoom: 9 });
      m.attributionControl.setPrefix('<a href="https://leafletjs.com">Leaflet</a>');
      L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
      }).addTo(m);
      L.control.zoom({ position: "bottomright" }).addTo(m);
      m.fitBounds(MOROCCO_BOUNDS, { padding: [12, 12] });
      loadBoundaries("country")
        .then((country) => {
          if (!cancelled)
            L.geoJSON(country as never, {
              interactive: false,
              style: { className: "ts-country" },
            }).addTo(m);
        })
        .catch(() => {});
      LRef.current = L;
      mapRef.current = m;
      layerRef.current = L.layerGroup().addTo(m);
      observer = new ResizeObserver(() => m.invalidateSize());
      observer.observe(el);
      setReady(true);
    });
    return () => {
      cancelled = true;
      observer?.disconnect();
      mapRef.current?.remove();
      mapRef.current = null;
    };
  }, []);

  useEffect(() => {
    const L = LRef.current;
    const layer = layerRef.current;
    if (!ready || !L || !layer || !map.data) return;
    const s = MAP_SCALES[metric];
    layer.clearLayers();
    for (const c of map.data.cities) {
      const v = value(c, metric);
      const d = metric === "temperature" ? c.temperature : c.precipitation;
      const significant = d !== null && d.confidence !== "none";
      const selected = c.id === selectedId;
      const text =
        v === null
          ? label("map_no_data")
          : `${formatSigned(lang, v, s.digits)} ${s.unit} ${label("per_decade")}`;
      L.circleMarker([c.lat, c.lon], {
        radius: selected ? 14 : 11,
        fillColor: v === null ? NO_DATA : sequential(v, s.min, s.max, s.stops),
        fillOpacity: significant ? 0.9 : 0.35,
        color: selected ? "oklch(0.72 0.15 72)" : significant ? INK : "oklch(0.22 0.045 160 / 0.5)",
        weight: selected ? 3 : significant ? 1.5 : 2,
        dashArray: significant || selected ? undefined : "3 4",
      })
        .bindTooltip(`<strong>${esc(c.name)}</strong><br>${esc(text)}`, {
          direction: "top",
          className: "ts-tooltip",
        })
        .on("click", () => onSelectRef.current(c.id))
        .addTo(layer);
    }
  }, [ready, map.data, metric, selectedId, label, lang]);

  const s = MAP_SCALES[metric];
  return (
    <section className="ts-card p-6 sm:p-8" aria-labelledby="trend-map-title">
      <div className="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
        <div className="max-w-2xl">
          <h2 id="trend-map-title" className="text-2xl font-light tracking-tight text-forest">
            {label("map_title")}
          </h2>
          <p className="mt-2 text-sm leading-relaxed text-forest/60">{label("map_desc")}</p>
        </div>
        <div role="group" className="flex shrink-0 gap-1 rounded-full border border-forest/12 p-1">
          {(["temperature", "precipitation"] as const).map((m) => (
            <button
              key={m}
              type="button"
              aria-pressed={metric === m}
              onClick={() => setMetric(m)}
              className={cn(
                "rounded-full px-4 py-2 text-xs font-semibold transition-colors duration-300",
                metric === m ? "bg-primary text-ivory" : "text-forest/65 hover:bg-primary/[0.08]",
              )}
            >
              {label(m === "temperature" ? "map_temp" : "map_rain")}
            </button>
          ))}
        </div>
      </div>

      {map.isError && (
        <ApiErrorPanel className="mt-6" error={map.error} onRetry={() => void map.refetch()} />
      )}
      <div className="relative mt-6">
        <div className="explore-map-frame relative h-[420px] overflow-hidden rounded-[1.5rem]">
          <div
            ref={containerRef}
            className="explore-map absolute inset-0"
            aria-label={label("map_title")}
          />
        </div>
        {!map.data && !map.isError && (
          <div className="absolute inset-0 grid place-items-center">
            <LoadingLines lines={2} className="w-64 bg-paper" />
          </div>
        )}
      </div>

      <div className="mt-4 flex flex-wrap items-center gap-x-6 gap-y-3 text-xs text-forest/60">
        <div className="flex items-center gap-2" dir="ltr">
          <span className="font-mono tabular-nums">
            {formatSigned(lang, s.min, metric === "temperature" ? 1 : 0)}
          </span>
          <span
            aria-hidden="true"
            className="h-2.5 w-40 rounded-full"
            style={{ background: `linear-gradient(to right, ${s.stops.join(",")})` }}
          />
          <span className="font-mono tabular-nums">
            {formatSigned(lang, s.max, metric === "temperature" ? 1 : 0)} {s.unit}
          </span>
        </div>
        <span className="flex items-center gap-2">
          <span
            aria-hidden="true"
            className="inline-block size-3.5 rounded-full border-2 border-dashed border-forest/50 bg-forest/10"
          />
          {label("map_faded")}
        </span>
      </div>
    </section>
  );
}
