import { useEffect, useState } from "react";
import { CheckCircle2, Info, LocateFixed, Loader2 } from "lucide-react";

import { ApiErrorPanel } from "@/components/agri/ApiStates";
import { CityPicker } from "@/components/agri/CityPicker";
import { FieldMap } from "@/components/agri/FieldMap";
import { Notice } from "@/components/explore/controls";
import { Button } from "@/components/ui/button";
import { useCreateField, useLabels } from "@/lib/api/queries";
import type { LocationPayload } from "@/lib/api/schemas";
import { StepCard } from "./StepCard";

/**
 * Step 1: the field. A preset city (GET /location) or a pin / the phone's position (POST /field), which the
 * server snaps to the NASA POWER grid and, the first time, fills with 40 years of data (20–90 s).
 */
export function FieldStep({
  cityId,
  location,
  onCity,
  title,
  help,
  total,
}: {
  cityId: number | null;
  location: LocationPayload | undefined;
  onCity: (id: number) => void;
  /** Defaults to the planner wording (also used by the land check with its own step title). */
  title?: string;
  help?: string;
  /** Steps of the page's form, when not the planner's three. */
  total?: number;
}) {
  const { label, meta } = useLabels();
  const createField = useCreateField();
  const [geoError, setGeoError] = useState(false);
  const [locating, setLocating] = useState(false);
  const [elapsed, setElapsed] = useState(0);
  const busy = createField.isPending;

  useEffect(() => {
    if (!busy) return;
    setElapsed(0);
    const started = Date.now();
    const id = window.setInterval(
      () => setElapsed(Math.round((Date.now() - started) / 1000)),
      1000,
    );
    return () => window.clearInterval(id);
  }, [busy]);

  const pick = (lat: number, lon: number) => {
    setGeoError(false);
    createField.mutate({ lat, lon }, { onSuccess: (data) => onCity(data.city.id) });
  };

  const locateMe = () => {
    if (!("geolocation" in navigator)) return setGeoError(true);
    setLocating(true);
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setLocating(false);
        pick(
          Math.round(pos.coords.latitude * 1e4) / 1e4,
          Math.round(pos.coords.longitude * 1e4) / 1e4,
        );
      },
      () => {
        setLocating(false);
        setGeoError(true);
      },
      { enableHighAccuracy: false, timeout: 15_000, maximumAge: 600_000 },
    );
  };

  const city = location?.city;
  const fallback = createField.data?.fallback ?? null;

  return (
    <StepCard
      n={1}
      total={total}
      title={title ?? label("step1_title")}
      help={help ?? label("step1_help")}
    >
      <div className="grid gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
        <div className="space-y-5">
          <CityPicker
            value={cityId}
            extraOption={city && !city.is_preset ? { id: city.id, name: city.name } : null}
            onChange={(c) => onCity(c.id)}
          />
          <div className="flex items-center gap-3 text-xs font-medium tracking-wide text-forest/45 uppercase">
            <span className="h-px flex-1 bg-forest/10" />
            {label("or")}
            <span className="h-px flex-1 bg-forest/10" />
          </div>
          <p className="text-sm text-forest/70">{label("pick_map")}</p>
          <Button
            type="button"
            variant="paper"
            className="h-11 px-5"
            onClick={locateMe}
            disabled={busy || locating}
          >
            {locating ? <Loader2 className="animate-spin" /> : <LocateFixed />}
            {locating ? label("locating") : label("use_location")}
          </Button>

          <div aria-live="polite" className="space-y-3">
            {busy && (
              <div className="rounded-2xl border border-primary/20 bg-primary/[0.05] p-4 text-sm text-forest">
                <div className="flex items-center gap-3">
                  <Loader2
                    aria-hidden="true"
                    className="size-4 shrink-0 animate-spin text-primary"
                  />
                  <span>{label("field_loading")}</span>
                  <span className="ms-auto font-mono text-xs text-forest/50 tabular-nums">
                    {elapsed}s
                  </span>
                </div>
              </div>
            )}
            {geoError && <p className="text-sm text-destructive">{label("geo_error")}</p>}
            {createField.isError && <ApiErrorPanel error={createField.error} />}
            {fallback && <Notice icon={<Info className="size-4" />}>{fallback.notice}</Notice>}
            {city && !busy && (
              <p className="flex items-start gap-2 text-sm text-forest">
                <CheckCircle2 aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-primary" />
                <span>{label("field_ready", { name: city.name })}</span>
              </p>
            )}
            {city && !city.is_preset && (
              <p className="text-xs leading-relaxed text-forest/55">{label("field_grid_note")}</p>
            )}
          </div>
        </div>

        <FieldMap
          className="h-[320px] sm:h-[380px]"
          ariaLabel={label("pick_map")}
          point={city ? { lat: city.lat, lon: city.lon } : null}
          onPick={(p) => pick(p.lat, p.lon)}
          disabled={busy}
          bounds={meta?.bounds}
        />
      </div>
    </StepCard>
  );
}
