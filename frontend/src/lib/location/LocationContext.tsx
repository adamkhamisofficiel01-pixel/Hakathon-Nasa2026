import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react";

/**
 * The farmer's current place, shared by Explore, the planner and the climate pages.
 * It is always a location the Laravel API knows (a preset city or a field snapped to the NASA POWER grid),
 * so every page can query it by id. Remembered per browser (best effort; the app works without storage).
 * A page URL (?city=) always wins over the remembered value.
 */
export interface AppLocation {
  cityId: number;
  /** Name as the server wrote it, in the language it was fetched in (field: "Point 31.50, −8.13"). */
  name: string;
  lat: number;
  lon: number;
  isPreset: boolean;
}

interface LocationValue {
  location: AppLocation | null;
  setLocation: (loc: AppLocation | null) => void;
}

const STORAGE_KEY = "terrascope.location";

const LocationContext = createContext<LocationValue>({ location: null, setLocation: () => {} });

function isAppLocation(v: unknown): v is AppLocation {
  if (typeof v !== "object" || v === null) return false;
  const o = v as Record<string, unknown>;
  return (
    typeof o["cityId"] === "number" &&
    typeof o["name"] === "string" &&
    typeof o["lat"] === "number" &&
    typeof o["lon"] === "number" &&
    typeof o["isPreset"] === "boolean"
  );
}

export function LocationProvider({ children }: { children: ReactNode }) {
  const [location, setLocationState] = useState<AppLocation | null>(null);

  // Restore after hydration (the server never knows the visitor's place).
  useEffect(() => {
    try {
      const raw = window.localStorage.getItem(STORAGE_KEY);
      const parsed: unknown = raw ? JSON.parse(raw) : null;
      if (isAppLocation(parsed)) setLocationState(parsed);
    } catch {
      /* storage unavailable or corrupt: start without a place */
    }
  }, []);

  const setLocation = useCallback((loc: AppLocation | null) => {
    setLocationState(loc);
    try {
      if (loc) window.localStorage.setItem(STORAGE_KEY, JSON.stringify(loc));
      else window.localStorage.removeItem(STORAGE_KEY);
    } catch {
      /* ignore */
    }
  }, []);

  const value = useMemo(() => ({ location, setLocation }), [location, setLocation]);
  return <LocationContext.Provider value={value}>{children}</LocationContext.Provider>;
}

export function useAppLocation() {
  return useContext(LocationContext);
}
