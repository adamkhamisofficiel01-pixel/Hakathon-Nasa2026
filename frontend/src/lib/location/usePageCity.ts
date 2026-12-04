import { useEffect } from "react";

import { useLocationData } from "@/lib/api/queries";
import { useAppLocation, type AppLocation } from "./LocationContext";

/**
 * The city id a tool page works on: the URL (?city=) wins, else the shared location remembered from
 * another page (Explore, planner, climate), which is then written into the URL so the page stays shareable.
 * The shared location is refreshed from the server answer (localized name, field or preset).
 */
export function usePageCity(urlCity: number | undefined, writeUrlCity: (id: number) => void) {
  const { location, setLocation } = useAppLocation();
  const cityId = urlCity ?? location?.cityId ?? null;

  useEffect(() => {
    if (urlCity === undefined && location) writeUrlCity(location.cityId);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- only when the remembered place arrives
  }, [urlCity, location?.cityId]);

  const data = useLocationData(cityId);
  const city = data.data?.city;

  useEffect(() => {
    if (!city) return;
    const next: AppLocation = {
      cityId: city.id,
      name: city.name,
      lat: city.lat,
      lon: city.lon,
      isPreset: city.is_preset,
    };
    if (
      !location ||
      location.cityId !== next.cityId ||
      location.name !== next.name ||
      location.isPreset !== next.isPreset
    ) {
      setLocation(next);
    }
  }, [city, location, setLocation]);

  return { cityId, location: data };
}
