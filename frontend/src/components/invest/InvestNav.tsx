import { Link } from "@tanstack/react-router";
import { Building2, Sprout } from "lucide-react";

import { useCities } from "@/lib/api/queries";
import { useI18n } from "@/lib/i18n";
import { geoRegionName } from "@/lib/terrascope/mappings";
import { REGIONS, type RegionName } from "@/lib/terrascope/regions";
import { cn } from "@/lib/utils";

export type InvestPath = "agri" | "realEstate";

/** The Explore region (map spelling) of an API city, when it is one of the 12 regions. */
function useRegionOf(cityId: number | null): RegionName | undefined {
  const cities = useCities();
  const region = cities.data?.cities.find((c) => c.id === cityId)?.region;
  if (!region) return undefined;
  const geo = geoRegionName(region);
  return (REGIONS as readonly string[]).includes(geo) ? (geo as RegionName) : undefined;
}

/**
 * Where the investor is: Home / Explore / Entrepreneur / current tool. "Entrepreneur" reopens Explore on the
 * entrepreneur profile of the place's region, so going back keeps the context. Field pins outside the preset
 * cities have no region in the list: the crumb then opens Explore without a region.
 */
export function InvestCrumbs({ cityId, current }: { cityId: number | null; current: string }) {
  const { t } = useI18n();
  const c = t.invest.crumbs;
  const region = useRegionOf(cityId);
  return (
    <nav aria-label={t.invest.crumbsLabel} className="ts-crumbs text-xs text-forest/55">
      <ol className="flex flex-wrap items-center">
        <li>
          <Link to="/" className="rounded transition-colors hover:text-primary">
            {c.home}
          </Link>
        </li>
        <li>
          <Link to="/explore" className="rounded transition-colors hover:text-primary">
            {c.explore}
          </Link>
        </li>
        <li>
          <Link
            to="/explore"
            search={region ? { profil: "entrepreneur", region } : { profil: "entrepreneur" }}
            className="rounded transition-colors hover:text-primary"
          >
            {c.entrepreneur}
          </Link>
        </li>
        <li aria-current="page" className="font-medium text-forest/80">
          {current}
        </li>
      </ol>
    </nav>
  );
}

/** Switch between the two investment paths, on the same place. */
export function PathSwitch({ active, cityId }: { active: InvestPath; cityId: number | null }) {
  const { t } = useI18n();
  const search = cityId !== null ? { city: cityId } : {};
  const item =
    "flex h-full min-h-9 items-center justify-center gap-2 rounded-xl px-3 py-1.5 text-center text-sm leading-tight font-medium transition-colors duration-300 sm:rounded-full sm:px-3.5";
  const on = "bg-forest text-ivory";
  const off = "text-forest/65 hover:bg-primary/[0.08] hover:text-forest";
  return (
    <nav aria-label={t.invest.switchLabel} className="w-full sm:w-auto">
      {/* Two equal columns on phones, a pill from sm up */}
      <ul className="grid grid-cols-2 gap-1 rounded-2xl border border-forest/12 bg-paper p-1 sm:inline-flex sm:rounded-full">
        <li>
          <Link
            to="/diagnostic"
            search={search}
            aria-current={active === "agri" ? "page" : undefined}
            className={cn(item, active === "agri" ? on : off)}
          >
            <Sprout aria-hidden="true" className="size-4" />
            {t.invest.agri.title}
          </Link>
        </li>
        <li>
          <Link
            to="/diagnostic-immobilier"
            search={search}
            aria-current={active === "realEstate" ? "page" : undefined}
            className={cn(item, active === "realEstate" ? on : off)}
          >
            <Building2 aria-hidden="true" className="size-4" />
            {t.invest.realEstate.title}
          </Link>
        </li>
      </ul>
    </nav>
  );
}

/** Breadcrumbs and path switch, above a tool page's title. */
export function InvestHeader({ active, cityId }: { active: InvestPath; cityId: number | null }) {
  const { t } = useI18n();
  const current = active === "agri" ? t.invest.agri.title : t.invest.realEstate.title;
  return (
    <div className="mb-8 flex flex-wrap items-center justify-between gap-4">
      <InvestCrumbs cityId={cityId} current={current} />
      <PathSwitch active={active} cityId={cityId} />
    </div>
  );
}
