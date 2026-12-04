import { useId } from "react";
import { Link } from "@tanstack/react-router";
import { CloudSun, Info, Sprout } from "lucide-react";

import { Button } from "@/components/ui/button";
import { useI18n } from "@/lib/i18n";
import { useAppLocation } from "@/lib/location/LocationContext";
import { Notice } from "./controls";
import { useReferenceCities } from "./useReferenceCities";

/**
 * From a region picked on the Explore map to the agricultural tools: the region's reference city (or a choice
 * among them) → the rotation planner or the climate analysis for that place. Nothing is computed for the
 * region itself: the analyses are per city / field cell, as the note says.
 */
export function RegionTools({ region }: { region: string }) {
  const { t } = useI18n();
  const { setLocation } = useAppLocation();
  const { options, city, setCityId } = useReferenceCities(region);
  const selectId = useId();

  if (!city) return null;

  const remember = () =>
    setLocation({ cityId: city.id, name: city.name, lat: city.lat, lon: city.lon, isPreset: true });

  return (
    <div className="space-y-4 rounded-2xl border border-primary/15 bg-paper p-4">
      <Notice icon={<Info className="size-4" />}>{t.agri.regionNote}</Notice>
      <ReferenceCity options={options} city={city} onChange={setCityId} selectId={selectId} />
      <div className="flex flex-wrap gap-2">
        <Button asChild variant="default" className="h-10 rounded-full px-4">
          <Link to="/planifier" search={{ city: city.id }} onClick={remember}>
            <Sprout />
            {t.agri.planHere}
          </Link>
        </Button>
        <Button asChild variant="paper" className="h-10 px-4">
          <Link to="/climat" search={{ city: city.id }} onClick={remember}>
            <CloudSun />
            {t.agri.climateHere}
          </Link>
        </Button>
      </div>
    </div>
  );
}

/** "Nearest reference city: X", or a choice when the region has several preset cities. */
export function ReferenceCity({
  options,
  city,
  onChange,
  selectId,
}: {
  options: { id: number; name: string }[];
  city: { id: number; name: string };
  onChange: (id: number) => void;
  selectId: string;
}) {
  const { t } = useI18n();
  if (options.length <= 1)
    return <p className="text-sm text-forest/70">{t.agri.nearestCity(city.name)}</p>;
  return (
    <label htmlFor={selectId} className="block text-sm text-forest/70">
      {t.agri.nearestCity("")}
      <select
        id={selectId}
        value={city.id}
        onChange={(e) => onChange(Number(e.target.value))}
        className="mt-1.5 block h-10 w-full cursor-pointer rounded-xl border border-forest/12 bg-paper px-3 text-sm text-forest"
      >
        {options.map((c) => (
          <option key={c.id} value={c.id}>
            {c.name}
          </option>
        ))}
      </select>
    </label>
  );
}
