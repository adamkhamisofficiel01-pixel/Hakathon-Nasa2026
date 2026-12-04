import { useEffect, useState } from "react";

import { useCities } from "@/lib/api/queries";
import type { City } from "@/lib/api/schemas";
import { useAppLocation } from "@/lib/location/LocationContext";
import { referenceCities } from "@/lib/terrascope/mappings";

/**
 * The API's preset cities that stand for an Explore region (its own cities, or the nearest one when it has
 * none), with the one currently chosen. Shared by the farmer (planner, climate) and entrepreneur (land check)
 * shortcuts so both always offer the same place. The place already chosen in another tool (shared location)
 * is preselected when it belongs to the region, so coming back to Explore keeps it.
 */
export function useReferenceCities(region: string) {
  const cities = useCities();
  const { location } = useAppLocation();
  const sharedId = location?.cityId;
  const [options, setOptions] = useState<City[]>([]);
  const [cityId, setCityId] = useState<number | null>(null);

  useEffect(() => {
    let cancelled = false;
    if (!cities.data) return;
    referenceCities(region, cities.data.cities)
      .then((list) => {
        if (cancelled) return;
        setOptions(list);
        setCityId((list.find((c) => c.id === sharedId) ?? list[0])?.id ?? null);
      })
      .catch(() => {
        if (!cancelled) setOptions([]);
      });
    return () => {
      cancelled = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- the shared place only seeds the first choice
  }, [region, cities.data]);

  const city = options.find((c) => c.id === cityId) ?? null;
  return { options, city, setCityId, loading: !cities.data, error: cities.isError };
}
