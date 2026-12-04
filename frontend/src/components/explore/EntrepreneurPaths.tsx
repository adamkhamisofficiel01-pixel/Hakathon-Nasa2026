import { useId } from "react";
import { Link } from "@tanstack/react-router";
import { ArrowRight, Building2, Check, Sprout, type LucideIcon } from "lucide-react";

import { useI18n } from "@/lib/i18n";
import { useAppLocation } from "@/lib/location/LocationContext";
import type { City } from "@/lib/api/schemas";
import { cn } from "@/lib/utils";
import { ReferenceCity } from "./RegionTools";
import { useReferenceCities } from "./useReferenceCities";

type PathKey = "agri" | "realEstate";

const PATHS: {
  key: PathKey;
  to: "/diagnostic" | "/diagnostic-immobilier";
  icon: LucideIcon;
  gold?: boolean;
}[] = [
  { key: "agri", to: "/diagnostic", icon: Sprout },
  { key: "realEstate", to: "/diagnostic-immobilier", icon: Building2, gold: true },
];

/**
 * Entrepreneur side of Explore: two investment paths on the same place. The selected region's reference
 * city (shared with the farmer shortcuts) is passed to both tools and remembered as the shared location.
 */
export function EntrepreneurPaths({ region }: { region?: string | undefined }) {
  const { t, place } = useI18n();
  const iv = t.invest;
  const selectId = useId();
  const refs = useReferenceCities(region ?? "");
  const city = region ? refs.city : null;

  return (
    <section aria-labelledby="invest-heading" className="@container space-y-5">
      <div>
        <p className="ts-eyebrow">{iv.eyebrow}</p>
        <h2
          id="invest-heading"
          className="mt-2 text-2xl font-light tracking-tight text-forest sm:text-3xl"
        >
          {iv.title}
        </h2>
        <p className="mt-2 max-w-xl text-sm leading-relaxed text-forest/65">{iv.intro}</p>
      </div>

      {region && city && (
        <div className="ts-card flex flex-wrap items-end justify-between gap-3 p-4">
          <div className="min-w-0 flex-1">
            <p className="text-xs font-semibold text-forest/50">{iv.forPlace(place(region))}</p>
            <div className="mt-1.5 max-w-xs">
              <ReferenceCity
                options={refs.options}
                city={city}
                onChange={refs.setCityId}
                selectId={selectId}
              />
            </div>
          </div>
        </div>
      )}

      <ul className="grid gap-4 @xl:grid-cols-2">
        {PATHS.map((p) => (
          <li key={p.key} className="flex">
            <PathCard path={p} city={city} />
          </li>
        ))}
      </ul>

      <p className="text-xs text-forest/45">{iv.dataNote}</p>
    </section>
  );
}

function PathCard({ path, city }: { path: (typeof PATHS)[number]; city: City | null }) {
  const { t } = useI18n();
  const { setLocation } = useAppLocation();
  const text = t.invest[path.key];
  const Icon = path.icon;
  const titleId = useId();
  return (
    <article aria-labelledby={titleId} className="ts-card ts-path-card flex w-full flex-col p-5">
      <div className="flex items-center justify-between gap-3">
        <span className={cn("ts-icon-tile", path.gold && "is-gold")} aria-hidden="true">
          <Icon className="size-5" strokeWidth={1.7} />
        </span>
        <span className="ts-tag">{text.tag}</span>
      </div>
      <h3 id={titleId} className="mt-4 text-lg font-semibold tracking-tight text-forest">
        {text.title}
      </h3>
      <p className="mt-1.5 text-sm leading-relaxed text-forest/65">{text.text}</p>
      <ul className="mt-4 space-y-2 text-sm text-forest/75">
        {text.points.map((point) => (
          <li key={point} className="flex gap-2">
            <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-primary" />
            {point}
          </li>
        ))}
      </ul>
      <div className="mt-auto pt-5">
        <Link
          to={path.to}
          search={city ? { city: city.id } : {}}
          onClick={() => {
            if (city)
              setLocation({
                cityId: city.id,
                name: city.name,
                lat: city.lat,
                lon: city.lon,
                isPreset: true,
              });
          }}
          className="group inline-flex h-11 w-full items-center justify-between gap-3 rounded-full bg-forest px-5 text-sm font-medium text-ivory transition-colors duration-300 hover:bg-primary focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:outline-none"
        >
          {text.cta}
          <ArrowRight
            aria-hidden="true"
            className="size-4 transition-transform duration-300 group-hover:translate-x-0.5 rtl:-scale-x-100 rtl:group-hover:-translate-x-0.5"
          />
        </Link>
      </div>
    </article>
  );
}
