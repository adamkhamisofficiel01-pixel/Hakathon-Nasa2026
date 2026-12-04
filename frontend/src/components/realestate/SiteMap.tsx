import { useEffect, useRef } from "react";

import { loadBoundaries } from "@/lib/terrascope/morocco";
import { cn } from "@/lib/utils";
import { climateCell, footprintRadius, type CellSteps } from "./geometry";

export interface SiteMapProps {
  site: { lat: number; lon: number };
  /** Plot area: drawn as a circle of the same area, only to show the order of magnitude. */
  hectares: number;
  /** Where soil and slope were sampled, when it differs from the site. */
  sample?: { lat: number; lon: number } | null | undefined;
  /** NASA POWER grid steps (degrees): the cell the climate figures describe. */
  cell: CellSteps;
  labels: { site: string; sample: string; cell: string; footprint: string };
  ariaLabel: string;
  className?: string;
}

/**
 * Read-only map of the screened site: the site, a circle with the plot's area, the soil and slope sample
 * point and the ≈ 50 km NASA POWER cell, so the scale of each dataset is visible. Neutral ink and gold only,
 * never a safety colour. Leaflet is imported in useEffect (it touches `window`, SSR).
 */
export function SiteMap({
  site,
  hectares,
  sample,
  cell,
  labels,
  ariaLabel,
  className,
}: SiteMapProps) {
  const ref = useRef<HTMLDivElement>(null);

  useEffect(() => {
    let cancelled = false;
    let map: import("leaflet").Map | undefined;
    let observer: ResizeObserver | undefined;

    import("leaflet").then(({ default: L }) => {
      const el = ref.current;
      if (cancelled || !el) return;
      map = L.map(el, { zoomControl: false, scrollWheelZoom: false, minZoom: 5, maxZoom: 17 });
      map.attributionControl.setPrefix('<a href="https://leafletjs.com">Leaflet</a>');
      L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
      }).addTo(map);
      L.control.zoom({ position: "bottomright" }).addTo(map);

      const hasSample =
        sample &&
        (Math.abs(sample.lat - site.lat) > 1e-4 || Math.abs(sample.lon - site.lon) > 1e-4);
      // Open on the plot and its sample point (bounds from coordinates: layers need a view first);
      // the cell rectangle stays reachable by zooming out.
      const view = L.latLng(site.lat, site.lon).toBounds(2 * footprintRadius(hectares));
      if (sample && hasSample) view.extend([sample.lat, sample.lon]);
      map.fitBounds(view.pad(0.8), { maxZoom: 16 });

      const ink = "oklch(0.22 0.045 160)";
      const gold = "oklch(0.72 0.15 72)";
      const c = climateCell(site.lat, site.lon, cell);
      L.rectangle(
        [
          [c.south, c.west],
          [c.north, c.east],
        ],
        {
          color: ink,
          weight: 1,
          opacity: 0.45,
          dashArray: "6 6",
          fillOpacity: 0.03,
          interactive: true,
        },
      )
        .bindTooltip(labels.cell, { className: "ts-tooltip", sticky: true })
        .addTo(map);

      L.circle([site.lat, site.lon], {
        radius: footprintRadius(hectares),
        color: gold,
        weight: 2,
        fillColor: gold,
        fillOpacity: 0.18,
      })
        .bindTooltip(labels.footprint, { className: "ts-tooltip" })
        .addTo(map);

      const pin = (cls: string) =>
        L.divIcon({
          className: "ts-marker-wrap",
          html: `<span class="ts-marker ${cls}"><span></span></span>`,
          iconSize: [28, 28],
          iconAnchor: [14, 14],
        });
      L.marker([site.lat, site.lon], { icon: pin("is-active ts-field-pin"), keyboard: false })
        .bindTooltip(labels.site, { className: "ts-tooltip", direction: "top", offset: [0, -12] })
        .addTo(map);

      if (sample && hasSample) {
        L.circleMarker([sample.lat, sample.lon], {
          radius: 6,
          color: ink,
          weight: 2,
          fillColor: "#fff",
          fillOpacity: 1,
        })
          .bindTooltip(labels.sample, { className: "ts-tooltip", direction: "top" })
          .addTo(map);
      }

      loadBoundaries("country")
        .then((country) => {
          if (!cancelled && map)
            L.geoJSON(country as never, {
              interactive: false,
              style: { className: "ts-country" },
            }).addTo(map);
        })
        .catch(() => {});

      observer = new ResizeObserver(() => map?.invalidateSize());
      observer.observe(el);
    });

    return () => {
      cancelled = true;
      observer?.disconnect();
      map?.remove();
    };
  }, [site.lat, site.lon, hectares, sample?.lat, sample?.lon, cell.lat_step, cell.lon_step]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <div className={cn("explore-map-frame relative overflow-hidden rounded-[1.5rem]", className)}>
      <div ref={ref} role="img" aria-label={ariaLabel} className="explore-map absolute inset-0" />
      <div
        aria-hidden="true"
        className="explore-map-edge pointer-events-none absolute inset-0 rounded-[1.5rem]"
      />
    </div>
  );
}
