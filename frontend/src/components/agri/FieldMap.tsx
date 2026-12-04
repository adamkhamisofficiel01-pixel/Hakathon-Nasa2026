import { useEffect, useRef, useState } from "react";
import type * as Leaflet from "leaflet";

import { loadBoundaries, MOROCCO_BOUNDS } from "@/lib/terrascope/morocco";
import { cn } from "@/lib/utils";

type LeafletNS = typeof Leaflet;

export interface MapPoint {
  lat: number;
  lon: number;
}

/**
 * A Morocco map where the farmer taps their field. Same look as the Explore map (tinted OSM tiles, country
 * outline, round zoom control). Leaflet is imported inside useEffect because it touches `window` (SSR).
 * Points outside `bounds` (the API's Morocco box) are ignored here; the server checks again.
 */
export function FieldMap({
  point,
  onPick,
  disabled = false,
  bounds,
  className,
  ariaLabel,
}: {
  point: MapPoint | null;
  onPick: (p: MapPoint) => void;
  disabled?: boolean;
  bounds?: { lat_min: number; lat_max: number; lon_min: number; lon_max: number } | undefined;
  className?: string;
  ariaLabel: string;
}) {
  const containerRef = useRef<HTMLDivElement>(null);
  const mapRef = useRef<Leaflet.Map | null>(null);
  const LRef = useRef<LeafletNS | null>(null);
  const markerRef = useRef<Leaflet.Marker | null>(null);
  const onPickRef = useRef(onPick);
  onPickRef.current = onPick;
  const disabledRef = useRef(disabled);
  disabledRef.current = disabled;
  const boundsRef = useRef(bounds);
  boundsRef.current = bounds;
  const [ready, setReady] = useState(false);

  useEffect(() => {
    let cancelled = false;
    let observer: ResizeObserver | undefined;

    import("leaflet").then(({ default: L }) => {
      const el = containerRef.current;
      if (cancelled || !el) return;
      const map = L.map(el, {
        zoomControl: false,
        minZoom: 4,
        maxZoom: 17,
        scrollWheelZoom: false,
      });
      map.attributionControl.setPrefix('<a href="https://leafletjs.com">Leaflet</a>');
      L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
      }).addTo(map);
      L.control.zoom({ position: "bottomright" }).addTo(map);
      map.fitBounds(MOROCCO_BOUNDS, { padding: [12, 12] });

      loadBoundaries("country")
        .then((country) => {
          if (!cancelled)
            L.geoJSON(country as never, {
              interactive: false,
              style: { className: "ts-country" },
            }).addTo(map);
        })
        .catch(() => {});

      map.on("click", (e: Leaflet.LeafletMouseEvent) => {
        if (disabledRef.current) return;
        const { lat, lng } = e.latlng;
        const b = boundsRef.current;
        if (b && (lat < b.lat_min || lat > b.lat_max || lng < b.lon_min || lng > b.lon_max)) return;
        onPickRef.current({ lat: Math.round(lat * 1e4) / 1e4, lon: Math.round(lng * 1e4) / 1e4 });
      });

      LRef.current = L;
      mapRef.current = map;
      observer = new ResizeObserver(() => map.invalidateSize());
      observer.observe(el);
      setReady(true);
    });

    return () => {
      cancelled = true;
      observer?.disconnect();
      mapRef.current?.remove();
      mapRef.current = null;
      markerRef.current = null;
    };
  }, []);

  // Keep the pin on the current place.
  useEffect(() => {
    const L = LRef.current;
    const map = mapRef.current;
    if (!ready || !L || !map) return;
    if (!point) {
      markerRef.current?.remove();
      markerRef.current = null;
      return;
    }
    const icon = L.divIcon({
      className: "ts-marker-wrap",
      html: '<span class="ts-marker is-active ts-field-pin"><span></span></span>',
      iconSize: [28, 28],
      iconAnchor: [14, 14],
    });
    if (markerRef.current) markerRef.current.setLatLng([point.lat, point.lon]);
    else
      markerRef.current = L.marker([point.lat, point.lon], {
        icon,
        keyboard: false,
        interactive: false,
      }).addTo(map);
    map.flyTo([point.lat, point.lon], Math.max(map.getZoom(), 8), { duration: 0.8 });
  }, [ready, point?.lat, point?.lon]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <div className={cn("explore-map-frame relative overflow-hidden rounded-[1.5rem]", className)}>
      <div
        ref={containerRef}
        role="application"
        aria-label={ariaLabel}
        className={cn(
          "explore-map absolute inset-0",
          disabled ? "cursor-wait" : "cursor-crosshair",
        )}
      />
      <div
        aria-hidden="true"
        className="explore-map-edge pointer-events-none absolute inset-0 rounded-[1.5rem]"
      />
    </div>
  );
}
