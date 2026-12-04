import { useState, type ReactNode } from "react";
import { Link } from "@tanstack/react-router";
import {
  ArrowRight,
  Check,
  CircleDashed,
  Eye,
  Printer,
  RotateCcw,
  Search,
  Share2,
  ShieldAlert,
  Square,
} from "lucide-react";

import { Vegetation } from "@/components/landcheck/NdviChart";
import { makeFormat } from "@/components/landcheck/format";
import { Button } from "@/components/ui/button";
import { useLabels } from "@/lib/api/queries";
import type { SiteScreening } from "@/lib/api/schemas";
import { useI18n } from "@/lib/i18n";
import { cn } from "@/lib/utils";
import { SiteMap } from "./SiteMap";

type Nature = SiteScreening["provenance"]["terrain"]["nature"];
type SectionKey =
  | "location"
  | "topography"
  | "flood"
  | "soil"
  | "vegetation"
  | "environment"
  | "checklist"
  | "sources";

const SECTIONS: SectionKey[] = [
  "location",
  "topography",
  "flood",
  "soil",
  "vegetation",
  "environment",
  "checklist",
  "sources",
];
const CHECKLIST = [
  "geotech",
  "flood",
  "zoning",
  "title",
  "access",
  "utilities",
  "permit",
  "authority",
] as const;
const PROVENANCE_ORDER = [
  "terrain",
  "soil",
  "vegetation",
  "heavy_rain",
  "temperature",
  "fire",
  "erosion",
] as const;

/**
 * Real-estate screening report (GET /api/v1/site-screening). What the data shows, what it suggests
 * investigating, and what TERRA SCOPE cannot assess, with the nature and scale of every source. It never
 * certifies a site, never scores it and uses no safety colours: ink, gold for "to investigate", dashes for
 * "not assessed". Interface text is the frontend's; texture and level names are the server's labels.
 */
export function SiteScreeningReport({ data, onNew }: { data: SiteScreening; onNew: () => void }) {
  const { t, place } = useI18n();
  const s = t.screening;
  const { label: L, meta } = useLabels();
  const f = makeFormat(meta?.locale ?? "fr");
  const [shared, setShared] = useState(false);
  const loc = data.location;
  const nat = (n: Nature) => s.sources.natures[n];
  const num = (v: number) => f.n(v, Number.isInteger(v) ? 0 : 1);
  const texture = (code: string) => L(`tex_${code}`) || code;

  const share = async () => {
    try {
      if (navigator.share) await navigator.share({ title: s.title, url: window.location.href });
      else await navigator.clipboard.writeText(window.location.href);
      setShared(true);
      window.setTimeout(() => setShared(false), 2500);
    } catch {
      /* dismissed */
    }
  };

  const observation = (o: SiteScreening["observations"][number]): string | null => {
    switch (o.code) {
      case "terrain":
        return s.obs.terrain(f.n(o.elevation ?? null), f.n(o.slope_pct, 1));
      case "soil":
        return o.texture ? s.obs.soil(texture(o.texture)) : null;
      case "heavy_rain":
        return o.median !== undefined && o.mm !== undefined
          ? s.obs.heavyRain(num(o.median), o.mm)
          : null;
      case "vegetation":
        return o.clear !== undefined && o.n !== undefined ? s.obs.vegetation(o.clear, o.n) : null;
      case "temperature":
        return o.slope !== undefined && o.slope !== null
          ? s.obs.temperature(f.signed(o.slope, 2))
          : null;
      case "fire":
        return o.years_near !== undefined && o.years !== undefined
          ? s.obs.fire(o.years_near, o.years)
          : null;
      default:
        return null;
    }
  };
  const observations = data.observations
    .map((o) => [o.code, observation(o)] as const)
    .filter((x): x is readonly [string, string] => x[1] !== null);
  const concernText = (code: string) => (s.concern as Record<string, string>)[code] ?? null;
  const concerns = data.concerns.filter((c) => concernText(c.code) !== null);
  const naText = (code: string) => (s.na as Record<string, string>)[code] ?? null;
  const notAssessed = data.not_assessed.filter((n) => naText(n.code) !== null);

  const sample = data.terrain?.sample ?? data.soil?.sample ?? null;
  const samplePoint =
    sample && sample.lat !== null && sample.lon !== null
      ? { lat: sample.lat, lon: sample.lon }
      : null;

  return (
    <article className="space-y-6" aria-labelledby="re-report-title">
      {/* Header */}
      <div className="flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
        <div className="min-w-0">
          <h2
            id="re-report-title"
            className="text-3xl font-light tracking-tight text-forest sm:text-4xl"
          >
            {s.reportTitle}
          </h2>
          <p className="mt-3 text-sm text-forest/60">
            {loc.name}
            {loc.region && <> · {place(loc.region)}</>} ·{" "}
            <bdi dir="ltr">{f.hectares(data.query.ha)}</bdi> {L("lc_ha") || "ha"}
          </p>
        </div>
        <div className="no-print flex flex-wrap gap-2">
          <Button type="button" variant="paper" className="h-10 px-4" onClick={onNew}>
            <RotateCcw />
            {s.newSite}
          </Button>
          <Button
            type="button"
            variant="paper"
            className="h-10 px-4"
            onClick={() => window.print()}
          >
            <Printer />
            {s.print}
          </Button>
          <Button type="button" variant="soft" className="h-10 px-4" onClick={() => void share()}>
            {shared ? <Check /> : <Share2 />}
            {shared ? s.copied : s.share}
          </Button>
        </div>
      </div>

      <p className="flex gap-3 rounded-2xl bg-gold/[0.12] p-4 text-sm leading-relaxed text-forest">
        <ShieldAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
        {s.certify}
      </p>

      {/* Map and the essentials at a glance */}
      <div className="grid gap-4 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
        <div>
          <SiteMap
            className="h-[340px] sm:h-[400px]"
            site={{ lat: loc.lat, lon: loc.lon }}
            hectares={data.query.ha}
            sample={samplePoint}
            cell={loc.climate_cell}
            labels={{
              site: s.location.site,
              sample: s.location.sample,
              cell: s.location.cell,
              footprint: s.location.footprint,
            }}
            ariaLabel={`${s.sections.location} — ${loc.name}`}
          />
          <MapLegend
            items={[
              ["site", s.location.site],
              ["footprint", s.location.footprint],
              ...(samplePoint ? ([["sample", s.location.sample]] as const) : []),
              ["cell", s.location.cell],
            ]}
          />
        </div>
        <dl className="grid grid-cols-2 content-start gap-3">
          <Tile
            label={s.topography.elevation}
            value={data.terrain?.elevation != null ? `${f.n(data.terrain.elevation)} m` : null}
            nature={data.terrain ? nat(data.provenance.terrain.nature) : null}
            natureKey={data.provenance.terrain.nature}
            na={s.flood.status}
          />
          <Tile
            label={s.topography.slope}
            value={data.terrain ? `${f.n(data.terrain.slope_pct, 1)} %` : null}
            nature={data.terrain ? nat(data.provenance.terrain.nature) : null}
            natureKey={data.provenance.terrain.nature}
            na={s.flood.status}
          />
          <Tile
            label={s.sources.names.soil}
            value={data.soil ? texture(data.soil.texture) : null}
            nature={data.soil ? nat(data.provenance.soil.nature) : null}
            natureKey={data.provenance.soil.nature}
            na={s.flood.status}
            text
          />
          <Tile
            label={s.sections.flood}
            value={null}
            nature={null}
            natureKey="modeled"
            na={s.flood.status}
          />
        </dl>
      </div>

      {/* Section index */}
      <nav aria-label={t.invest.sectionsNav} className="no-print">
        <ol className="flex flex-wrap gap-1.5">
          {SECTIONS.map((k, i) => (
            <li key={k}>
              <a
                href={`#re-sec-${k}`}
                className="inline-flex h-8 items-center gap-1.5 rounded-full border border-forest/12 px-3 text-xs text-forest/70 transition-colors hover:border-primary/40 hover:text-forest"
              >
                <span className="font-mono text-[10px] text-primary">
                  {String(i + 1).padStart(2, "0")}
                </span>
                {s.sections[k]}
              </a>
            </li>
          ))}
        </ol>
      </nav>

      {/* 1. Location */}
      <Section k="location" n={1} title={s.sections.location}>
        <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
          <Fact label={s.location.coordinates}>
            <bdi dir="ltr">
              {loc.lat.toFixed(4)}, {loc.lon.toFixed(4)}
            </bdi>
          </Fact>
          {loc.region && <Fact label={s.location.region}>{place(loc.region)}</Fact>}
          <Fact label={s.location.area}>
            <bdi dir="ltr">{f.hectares(data.query.ha)}</bdi> {L("lc_ha") || "ha"}
          </Fact>
          {loc.nearest_preset && <Fact label={s.location.nearest}>{loc.nearest_preset}</Fact>}
        </dl>
      </Section>

      {/* 2. Topography */}
      <Section
        k="topography"
        n={2}
        title={s.sections.topography}
        nature={data.terrain ? data.provenance.terrain.nature : null}
      >
        {data.terrain ? (
          <>
            <dl className="grid grid-cols-2 gap-3 sm:max-w-md">
              <Figure label={s.topography.elevation}>
                {data.terrain.elevation !== null ? `${f.n(data.terrain.elevation)} m` : "–"}
              </Figure>
              <Figure label={s.topography.slope}>{f.n(data.terrain.slope_pct, 1)} %</Figure>
            </dl>
            <Note>
              {s.topography.slopeHelp} {data.provenance.terrain.source}.
            </Note>
          </>
        ) : (
          <NotAssessed status={s.flood.status}>{s.na.terrain}</NotAssessed>
        )}
      </Section>

      {/* 3. Flood: never inferred from rainfall */}
      <Section k="flood" n={3} title={s.sections.flood}>
        <NotAssessed status={s.flood.status}>{s.flood.why}</NotAssessed>
        {data.heavy_rain && (
          <p className="mt-4 text-sm leading-relaxed text-forest/75">
            {s.flood.observation(
              num(data.heavy_rain.median),
              data.heavy_rain.mm,
              num(data.heavy_rain.max),
            )}
          </p>
        )}
        <p className="mt-4 flex gap-2 text-sm font-medium text-forest">
          <Search aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-gold" />
          {s.flood.action}
        </p>
      </Section>

      {/* 4. Soil: environmental properties, explicitly not geotechnical */}
      <Section
        k="soil"
        n={4}
        title={s.sections.soil}
        nature={data.soil ? data.provenance.soil.nature : null}
      >
        <p className="mb-5 rounded-2xl border border-forest/12 bg-forest/[0.03] p-4 text-sm leading-relaxed text-forest/80">
          {s.soil.notGeotech}
        </p>
        {data.soil ? (
          <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <Figure label={s.soil.texture} small>
              {texture(data.soil.texture)}
            </Figure>
            <Figure label={s.soil.fractions} small>
              {f.n(data.soil.clay)} / {f.n(data.soil.sand)} / {f.n(data.soil.silt)} %
            </Figure>
            <Figure label={s.soil.ph} small>
              {f.n(data.soil.ph, 1)}
            </Figure>
            <Figure label={s.soil.soc} small>
              {f.n(data.soil.soc, 1)} g/kg
            </Figure>
            {data.soil.k_factor !== null && (
              <Figure label={s.soil.k} small>
                {f.n(data.soil.k_factor, 3)}
              </Figure>
            )}
          </dl>
        ) : (
          <NotAssessed status={s.flood.status}>{s.soil.missing}</NotAssessed>
        )}
      </Section>

      {/* 5. Vegetation and land use */}
      <Section
        k="vegetation"
        n={5}
        title={s.sections.vegetation}
        nature={data.vegetation ? data.provenance.vegetation.nature : null}
      >
        <p className="mb-4 text-sm text-forest/65">{s.vegetation.disclaimer}</p>
        {data.vegetation ? (
          <Vegetation veg={data.vegetation} f={f} />
        ) : (
          <NotAssessed status={s.flood.status}>{s.vegetation.missing}</NotAssessed>
        )}
      </Section>

      {/* 6. Observed / to investigate / not assessed */}
      <Section k="environment" n={6} title={s.sections.environment}>
        <div className="grid gap-4 lg:grid-cols-3">
          <Column
            kind="observed"
            icon={<Eye className="size-4" />}
            title={s.environment.observed}
            help={s.environment.observedHelp}
          >
            <ul className="space-y-2.5">
              {observations.map(([code, text]) => (
                <li key={code} className="text-sm leading-relaxed text-forest/80">
                  {text}
                </li>
              ))}
            </ul>
          </Column>
          <Column
            kind="concerns"
            icon={<Search className="size-4" />}
            title={s.environment.concerns}
            help={s.environment.concernsHelp}
          >
            {concerns.length ? (
              <ul className="space-y-3">
                {concerns.map((c) => (
                  <li key={c.code} className="text-sm leading-relaxed text-forest/80">
                    {c.level && (
                      <span className="me-1.5 text-xs">
                        {s.levelPrefix} <span className="lc-level">{L(`lc_lvl_${c.level}`)}</span> ·
                      </span>
                    )}
                    {concernText(c.code)}
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-sm text-forest/65">{s.environment.noConcerns}</p>
            )}
          </Column>
          <Column
            kind="na"
            icon={<CircleDashed className="size-4" />}
            title={s.environment.notAssessed}
            help={s.environment.notAssessedHelp}
          >
            <ul className="space-y-2">
              {notAssessed.map((n) => (
                <li key={n.code} className="text-sm leading-relaxed text-forest/70">
                  {naText(n.code)}
                </li>
              ))}
            </ul>
          </Column>
        </div>
      </Section>

      {/* 7. Before buying */}
      <Section k="checklist" n={7} title={s.sections.checklist}>
        <ul className="grid gap-x-8 gap-y-3 sm:grid-cols-2">
          {CHECKLIST.map((k) => (
            <li key={k} className="flex gap-3 text-sm leading-relaxed text-forest/85">
              <Square aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-forest/40" />
              {s.checklist[k]}
            </li>
          ))}
        </ul>
      </Section>

      {/* 8. Sources and method */}
      <Section k="sources" n={8} title={s.sections.sources}>
        <div className="-mx-2 overflow-x-auto px-2">
          <table className="lc-table w-full min-w-[560px] text-sm">
            <thead>
              <tr>
                <th scope="col">{s.sources.indicator}</th>
                <th scope="col">{s.sources.source}</th>
                <th scope="col">{s.sources.nature}</th>
                <th scope="col">{s.sources.resolution}</th>
              </tr>
            </thead>
            <tbody>
              {PROVENANCE_ORDER.map((k) => {
                const p = data.provenance[k];
                return (
                  <tr key={k}>
                    <th scope="row">{s.sources.names[k]}</th>
                    <td className="text-forest/75">
                      <bdi dir="ltr">{p.source}</bdi>
                      {p.derived && (
                        <span className="mt-0.5 block text-xs text-forest/50">
                          <bdi dir="ltr">{p.derived}</bdi>
                        </span>
                      )}
                    </td>
                    <td>
                      <span className="ts-nature" data-nature={p.nature}>
                        {nat(p.nature)}
                      </span>
                    </td>
                    <td className="text-forest/70">
                      <bdi dir="ltr">{p.resolution}</bdi>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
        <Note>{s.certify}</Note>
      </Section>

      <div className="no-print flex justify-end">
        <Button asChild variant="paper" className="h-11 px-5">
          <Link to="/diagnostic" search={{ city: loc.id, ha: data.query.ha }}>
            {s.toAgri}
            <ArrowRight className="rtl:-scale-x-100" />
          </Link>
        </Button>
      </div>
    </article>
  );
}

// ------------------------------------------------------------------ building blocks

function Section({
  k,
  n,
  title,
  nature,
  children,
}: {
  k: SectionKey;
  n: number;
  title: string;
  nature?: Nature | null;
  children: ReactNode;
}) {
  const { t } = useI18n();
  return (
    <section
      id={`re-sec-${k}`}
      aria-labelledby={`re-sec-${k}-title`}
      className="ts-card print-plain scroll-mt-28 p-6 sm:p-8"
    >
      <div className="flex flex-wrap items-baseline justify-between gap-3">
        <h2 id={`re-sec-${k}-title`} className="ts-section-title flex items-baseline gap-3">
          <span className="font-mono text-sm text-primary">{String(n).padStart(2, "0")}</span>
          {title}
        </h2>
        {nature && (
          <span className="ts-nature" data-nature={nature}>
            {t.screening.sources.natures[nature]}
          </span>
        )}
      </div>
      <div className="mt-5">{children}</div>
    </section>
  );
}

function Tile({
  label,
  value,
  nature,
  natureKey,
  na,
  text = false,
}: {
  label: string;
  value: string | null;
  nature: string | null;
  natureKey: Nature;
  na: string;
  text?: boolean;
}) {
  return (
    <div
      className={cn(
        "flex min-h-[7.5rem] flex-col rounded-2xl border p-4",
        value === null ? "border-dashed border-forest/20" : "border-forest/10 bg-paper",
      )}
    >
      <dt className="text-xs font-semibold text-forest/60">{label}</dt>
      <dd className="mt-auto pt-3">
        {value === null ? (
          <span className="text-sm font-medium text-forest/55">{na}</span>
        ) : (
          <span className={text ? "text-base font-medium text-forest" : "ts-metric"}>
            {text ? value : <bdi dir="ltr">{value}</bdi>}
          </span>
        )}
        {nature && (
          <span className="mt-2 block">
            <span className="ts-nature" data-nature={natureKey}>
              {nature}
            </span>
          </span>
        )}
      </dd>
    </div>
  );
}

function Figure({
  label,
  children,
  small = false,
}: {
  label: string;
  children: ReactNode;
  small?: boolean;
}) {
  return (
    <div className="rounded-2xl border border-forest/10 p-4">
      <dt className="text-xs font-semibold text-forest/60">{label}</dt>
      <dd className={cn("mt-2", small ? "text-base font-medium text-forest" : "ts-metric")}>
        <bdi dir={small ? undefined : "ltr"}>{children}</bdi>
      </dd>
    </div>
  );
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div>
      <dt className="text-xs font-semibold text-forest/55">{label}</dt>
      <dd className="mt-1 text-sm text-forest">{children}</dd>
    </div>
  );
}

function Note({ children }: { children: ReactNode }) {
  return <p className="mt-4 text-xs leading-relaxed text-forest/55">{children}</p>;
}

/** "Not assessed": dashed frame and grey ink, never a colour that could read as safe or unsafe. */
function NotAssessed({ status, children }: { status: string; children: ReactNode }) {
  return (
    <p className="rounded-2xl border border-dashed border-forest/25 bg-forest/[0.02] p-4 text-sm leading-relaxed text-forest/70">
      <strong className="me-1 font-semibold text-forest/85">{status}.</strong>
      {children}
    </p>
  );
}

function Column({
  kind,
  icon,
  title,
  help,
  children,
}: {
  kind: "observed" | "concerns" | "na";
  icon: ReactNode;
  title: string;
  help: string;
  children: ReactNode;
}) {
  return (
    <div className="ts-screen-col rounded-2xl border border-forest/10 p-5" data-kind={kind}>
      <h3 className="flex items-center gap-2 text-sm font-semibold text-forest">
        <span aria-hidden="true" className="text-forest/60">
          {icon}
        </span>
        {title}
      </h3>
      <p className="mt-1 text-xs text-forest/55">{help}</p>
      <div className="mt-4">{children}</div>
    </div>
  );
}

function MapLegend({ items }: { items: readonly (readonly [string, string])[] }) {
  return (
    <ul className="mt-3 grid gap-1.5 text-xs text-forest/60 sm:grid-cols-2">
      {items.map(([k, text]) => (
        <li key={k} className="flex items-start gap-2">
          <span aria-hidden="true" className={cn("mt-1 inline-block shrink-0", LEGEND_SWATCH[k])} />
          {text}
        </li>
      ))}
    </ul>
  );
}

const LEGEND_SWATCH: Record<string, string> = {
  site: "size-2.5 rounded-full bg-primary ring-2 ring-primary/25",
  footprint: "size-2.5 rounded-full border-2 border-gold bg-gold/20",
  sample: "size-2.5 rounded-full border-2 border-forest bg-white",
  cell: "h-2.5 w-3.5 border border-dashed border-forest/60",
};
