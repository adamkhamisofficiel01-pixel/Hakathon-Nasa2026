import type { ReactNode } from "react";
import { Link } from "@tanstack/react-router";
import { AlertTriangle, ArrowRight, Check, Printer, RotateCcw, Share2, Sprout } from "lucide-react";
import { useState } from "react";

import { Button } from "@/components/ui/button";
import { useLabels } from "@/lib/api/queries";
import type { LandCheck } from "@/lib/api/schemas";
import { cn } from "@/lib/utils";
import { levelFromClass, makeFormat } from "./format";
import { ClassBadge, LandCheckGlance } from "./LandCheckGlance";
import { Vegetation } from "./NdviChart";

/**
 * The land check report, section by section as terra-scope-backend/resources/views/land-check.blade.php:
 * same order, same wording (server labels lc_*), same figures (GET /api/v1/land-check). It never says
 * "buy" or "don't buy" and uses neutral badges for classes (no good/bad colours), like the Blade page.
 */
export function LandCheckReport({ data, onNew }: { data: LandCheck; onNew: () => void }) {
  const { label: L, meta } = useLabels();
  const [shared, setShared] = useState(false);
  const r = data.report;
  const f = makeFormat(meta?.locale ?? "fr");
  const crop = (k: string | null | undefined) => (k ? (meta?.crops[k]?.name ?? k) : "");
  const badge = (c: string | null | undefined) => L(`badge_${c ?? "none"}`);
  const cl = r.climate;
  const dr = r.water.drought;
  const irr = r.water.irrigation;

  const share = async () => {
    try {
      if (navigator.share)
        await navigator.share({ title: L("lc_title"), url: window.location.href });
      else await navigator.clipboard.writeText(window.location.href);
      setShared(true);
      window.setTimeout(() => setShared(false), 2500);
    } catch {
      /* dismissed */
    }
  };

  // Irrigation crops shown: every crop when irrigation is planned, else the rotations' crops + the reference crop.
  const irrigationCrops = irr
    ? r.mode === "irrigated"
      ? Object.keys(irr.crops)
      : [...new Set([...r.rotations.flatMap((x) => x.sequence), r.summary.crop])].filter(
          (k): k is string => !!k && k in irr.crops,
        )
    : [];

  const heatClass =
    r.crops[r.summary.crop ?? "durum_wheat"]?.[r.mode]?.factors["spring_heat"] ?? null;
  const hr = r.water.heavy_rain;
  const fi = r.fire;
  const risks: [string, string, string | null, Record<string, string | number>][] = [
    ["drought", levelFromClass(dr?.class), "medium", {}],
    ["heat", levelFromClass(heatClass), "medium", {}],
    [
      "heavy_rain",
      hr?.level ?? "na",
      hr ? "medium" : null,
      hr
        ? { mm: hr.mm, median: f.n(hr.median, 1), recent: f.n(hr.recent_mean, 1), max: f.n(hr.max) }
        : { mm: 30, median: "–", recent: "–", max: "–" },
    ],
    [
      "erosion",
      r.erosion?.level ?? "na",
      r.erosion ? "low" : null,
      r.erosion ? { k: f.n(r.erosion.k, 3), slope: f.n(r.erosion.slope_pct, 1) } : {},
    ],
    [
      "fire",
      fi?.level ?? "na",
      fi ? "medium" : null,
      fi
        ? {
            near: fi.near_km,
            far: fi.far_km,
            yn: fi.years_near,
            yf: fi.years_far,
            n: fi.years_covered,
            from: fi.from,
            to: fi.to,
          }
        : {},
    ],
    ["flood", "na", null, {}],
  ];
  const hasLabel = (k: string) => typeof meta?.labels[k] === "string";

  return (
    <article className="space-y-6" aria-labelledby="lc-report-title">
      <div className="flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
        <div>
          <h2
            id="lc-report-title"
            className="text-3xl font-light tracking-tight text-forest sm:text-4xl"
          >
            {L("lc_report_title")}
          </h2>
          <p className="mt-2 text-sm text-forest/60">
            {data.location.name} · <bdi dir="ltr">{f.hectares(r.hectares)}</bdi> {L("lc_ha")} ·{" "}
            {r.mode === "irrigated" ? L("lc_irrigation_planned") : L("rainfed")}
          </p>
        </div>
        <div className="no-print flex flex-wrap gap-2">
          <Button type="button" variant="paper" className="h-10 px-4" onClick={onNew}>
            <RotateCcw />
            {L("lc_new")}
          </Button>
          <Button
            type="button"
            variant="paper"
            className="h-10 px-4"
            onClick={() => window.print()}
          >
            <Printer />
            {L("print")}
          </Button>
          <Button type="button" variant="soft" className="h-10 px-4" onClick={() => void share()}>
            {shared ? <Check /> : <Share2 />}
            {shared ? L("copied") : L("lc_share")}
          </Button>
        </div>
      </div>

      <p className="rounded-2xl bg-gold/[0.12] p-4 text-sm leading-relaxed text-forest">
        {L("lc_screening")}
      </p>

      {/* Reading aids (key figures, S1–N, section index): same data and labels as the sections below */}
      <LandCheckGlance
        data={data}
        f={f}
        sections={[
          L("lc_s_summary"),
          L("lc_s_soil"),
          L("lc_s_climate"),
          L("lc_s_water"),
          L("lc_s_risks"),
          L("lc_s_potential"),
          L("lc_s_cannot"),
          L("lc_s_checks"),
          L("lc_s_sources"),
        ]}
      />

      {/* 1. Summary */}
      <Section n={1} title={L("lc_s_summary")}>
        {r.summary.class ? (
          <>
            <div className="flex items-center gap-5">
              <ClassBadge cls={r.summary.class} big />
              <div>
                <p className="text-xl font-medium text-forest">
                  {L(`lc_class_${r.summary.class}`)}
                </p>
                <p className="text-sm text-forest/65">
                  {L("lc_ref_use", { crop: crop(r.summary.crop) })}
                </p>
              </div>
            </div>
            <p className="mt-5 text-sm text-forest/80">
              <strong className="text-forest">{L("lc_limiting")} :</strong>{" "}
              {r.summary.limiting
                ? `${L(`lc_f_${r.summary.limiting}`)} — ${L(`lc_lim_${r.summary.limiting}`)}`
                : L("lc_lim_none")}
            </p>
            {r.summary.opportunities.length > 0 && (
              <>
                <p className="mt-4 text-sm font-semibold text-forest">{L("lc_opportunities")} :</p>
                <ul className="mt-2 list-disc space-y-1 ps-5 text-sm text-forest/75">
                  {r.summary.opportunities.map((o) => (
                    <li key={o.code}>
                      {L(
                        `lc_opp_${o.code}`,
                        o.crops ? { crops: f.join(o.crops.map(crop)) } : undefined,
                      )}
                    </li>
                  ))}
                </ul>
              </>
            )}
          </>
        ) : (
          <NotAssessed>{L("lc_no_climate")}</NotAssessed>
        )}
        <div className="mt-6 rounded-2xl border border-forest/10 p-4">
          <p className="text-sm text-forest">
            <strong>{L("lc_data_conf")} :</strong>{" "}
            <span className="ts-evidence" data-level={confLevel(r.summary.confidence.level)}>
              {L(`lc_conf_${r.summary.confidence.level}`)}
            </span>
          </p>
          <ul className="mt-3 list-disc space-y-1 ps-5 text-xs leading-relaxed text-forest/60">
            {r.summary.confidence.reasons.map((c, i) => (
              <li key={`${c.code}-${i}`}>
                {L(`lc_cr_${c.code}`, {
                  n: c.n ?? "",
                  km: c.km ?? "",
                  pct: c.pct ?? "",
                  sources: c.sources ? f.join(c.sources.map((s) => L(`lc_src_${s}`))) : "",
                })}
              </li>
            ))}
          </ul>
        </div>
      </Section>

      {/* 2. Soil and relief */}
      <Section n={2} title={L("lc_s_soil")}>
        {r.soil ? (
          <>
            <Table>
              <Row th={L("texture")}>
                <td>
                  {L(`tex_${r.soil.texture}`)} ({L(`texgrp_${r.soil.texture_group}`)})
                </td>
                <Help>{L(`lc_tex_${r.soil.texture_group}`)}</Help>
              </Row>
              <Row th={L("lc_ph")}>
                <td>
                  <bdi dir="ltr">{f.n(r.soil.ph, 1)}</bdi>
                </td>
                <Help>{r.soil.ph_band ? L(`lc_ph_${r.soil.ph_band}`) : ""}</Help>
              </Row>
              <Row th={L("lc_soc")}>
                <td>
                  <bdi dir="ltr">{f.n(r.soil.soc, 1)} g/kg</bdi> · {L("lc_om")}{" "}
                  <bdi dir="ltr">{f.n(r.soil.om_percent, 1)} %</bdi>
                </td>
                <Help>{r.soil.organic_matter ? L(`lc_om_${r.soil.organic_matter}`) : ""}</Help>
              </Row>
              <Row th={L("lc_nitrogen")}>
                <td>
                  <bdi dir="ltr">{f.n(r.soil.nitrogen, 2)} g/kg</bdi>
                </td>
                <Help>{L("lc_nitrogen_help")}</Help>
              </Row>
              <Row th={L("lc_fractions")}>
                <td>
                  <bdi dir="ltr">
                    {f.n(r.soil.clay)} / {f.n(r.soil.sand)} / {f.n(r.soil.silt)} %
                  </bdi>
                </td>
                <Help>{L("lc_fractions_help")}</Help>
              </Row>
              {r.soil.k_factor !== null && (
                <Row th={L("lc_kfactor")}>
                  <td>
                    <bdi dir="ltr">{f.n(r.soil.k_factor, 3)}</bdi>{" "}
                    <small className="text-forest/50">t·ha·h/(ha·MJ·mm)</small>
                  </td>
                  <Help>{L("lc_kfactor_help")}</Help>
                </Row>
              )}
            </Table>
            <Meta>
              {L("lc_soil_source")}{" "}
              {r.soil.sample.lat !== null &&
                L("soilgrids_sample", {
                  lat: f.n(r.soil.sample.lat, 2),
                  lon: f.n(r.soil.sample.lon, 2),
                })}
            </Meta>
          </>
        ) : (
          <NotAssessed>{L("lc_soil_missing")}</NotAssessed>
        )}

        <Sub>{L("lc_relief")}</Sub>
        {r.terrain ? (
          <>
            <Table>
              <Row th={L("lc_elevation")}>
                <td>
                  <bdi dir="ltr">{f.n(r.terrain.elevation)} m</bdi>
                </td>
                <td />
              </Row>
              <Row th={L("lc_f_slope")}>
                <td>
                  <bdi dir="ltr">{f.n(r.terrain.slope_pct, 1)} %</bdi>{" "}
                  <ClassBadge cls={r.terrain.class} />
                </td>
                <Help>{L(`lc_slope_${r.terrain.class}`)}</Help>
              </Row>
            </Table>
            <Meta>
              {L("lc_relief_source", {
                lat: f.n(r.terrain.sample.lat, 3),
                lon: f.n(r.terrain.sample.lon, 3),
              })}
            </Meta>
          </>
        ) : (
          <NotAssessed>{L("lc_relief_missing")}</NotAssessed>
        )}
      </Section>

      {/* 3. Climate */}
      <Section n={3} title={L("lc_s_climate")}>
        {cl.season_rain ? (
          <>
            <Table head={["", L("lc_typical"), L("lc_recent"), L("lc_trend")]}>
              {cl.temperature && (
                <Row th={L("lc_mean_temp")}>
                  <td>
                    <bdi dir="ltr">{f.n(cl.temperature.baseline_mean, 1)} °C</bdi>{" "}
                    <small className="text-forest/50">(1991–2020)</small>
                  </td>
                  <td>
                    <bdi dir="ltr">{f.n(cl.temperature.recent_mean, 1)} °C</bdi>{" "}
                    <small className="text-forest/50">
                      <bdi dir="ltr">
                        ({cl.temperature.recent_from}–{cl.temperature.recent_to})
                      </bdi>
                    </small>
                  </td>
                  <td>
                    <bdi dir="ltr">{f.signed(cl.temperature.slope_per_decade, 2)} °C</bdi>{" "}
                    {L("per_decade")}{" "}
                    <span className="ts-evidence" data-level={cl.temperature.confidence}>
                      {badge(cl.temperature.confidence)}
                    </span>
                  </td>
                </Row>
              )}
              {(
                [
                  ["season_rain", "mm", 0],
                  ["spring_heat_days", "days", 1],
                  ["frost_days", "days", 1],
                ] as const
              ).map(([k, unit, d]) => {
                const i = cl[k];
                if (!i) return null;
                return (
                  <Row key={k} th={L(`lc_ind_${k}`)}>
                    <td>
                      <bdi dir="ltr">{f.n(i.median, d)}</bdi> {L(`lc_unit_${unit}`)}
                      {k === "season_rain" && (
                        <small className="text-forest/50">
                          {" "}
                          · {L("lc_dry_year")} <bdi dir="ltr">{f.n(i.p20)}</bdi>
                        </small>
                      )}
                    </td>
                    <td>
                      <bdi dir="ltr">{f.n(i.recent_mean, d)}</bdi> {L(`lc_unit_${unit}`)}{" "}
                      <small className="text-forest/50">
                        <bdi dir="ltr">
                          ({i.recent_from}–{i.recent_to})
                        </bdi>
                      </small>
                    </td>
                    <td>
                      <bdi dir="ltr">{f.signed(i.slope_per_decade, d)}</bdi> {L("per_decade")}{" "}
                      <span className="ts-evidence" data-level={i.confidence}>
                        {badge(i.confidence)}
                      </span>
                    </td>
                  </Row>
                );
              })}
            </Table>
            <Meta>
              {L("lc_climate_source", {
                from: cl.season_rain.from,
                to: cl.season_rain.to,
                n: cl.season_rain.n,
              })}
            </Meta>
          </>
        ) : (
          <NotAssessed>{L("lc_no_climate")}</NotAssessed>
        )}
      </Section>

      {/* 4. Water */}
      <Section n={4} title={L("lc_s_water")}>
        {dr ? (
          <>
            <p className="text-sm text-forest/75">
              {L("lc_drought_def", { mm: f.n(dr.threshold_mm), median: f.n(dr.median_mm) })}
            </p>
            <div className="mt-4 grid gap-3 sm:grid-cols-3">
              <Stat
                title={L("lc_drought_base")}
                value={`${f.n(dr.baseline_pct)} %`}
                meta="1991–2020"
              />
              <Stat
                title={L("lc_drought_recent")}
                value={`${f.n(dr.recent_pct)} %`}
                meta={
                  <>
                    <bdi dir="ltr">
                      {dr.recent_from}–{dr.recent_to}
                    </bdi>
                    {dr.drought_years.length > 0 && (
                      <>
                        {" "}
                        · {L("lc_drought_years")} <bdi dir="ltr">{dr.drought_years.join(", ")}</bdi>
                      </>
                    )}
                  </>
                }
              />
              {r.water.wetness && (
                <Stat
                  title={L("lc_wetness")}
                  value={f.n(r.water.wetness.median, 2)}
                  meta={
                    <>
                      {L("lc_trend")}{" "}
                      <bdi dir="ltr">{f.signed(r.water.wetness.slope_per_decade, 3)}</bdi>{" "}
                      {L("per_decade")} · {badge(r.water.wetness.confidence)}
                    </>
                  }
                />
              )}
            </div>
            <Meta>{L("lc_wetness_help")}</Meta>
          </>
        ) : (
          <NotAssessed>{L("lc_no_climate")}</NotAssessed>
        )}

        <Sub>{L("lc_irr_title")}</Sub>
        {irr ? (
          <>
            <p className="text-sm text-forest/75">{L("lc_irr_intro")}</p>
            <Table
              head={[
                "",
                L("lc_irr_median"),
                L("lc_irr_dry"),
                L("lc_irr_volume", {
                  ha: f.n(r.hectares, Math.floor(r.hectares) === r.hectares ? 0 : 1),
                }),
              ]}
            >
              {irrigationCrops.map((k) => {
                const c = irr.crops[k]!;
                return (
                  <Row key={k} th={crop(k)}>
                    <td>
                      <bdi dir="ltr">≈ {f.n(c.median_mm)} mm</bdi>
                    </td>
                    <td>
                      <bdi dir="ltr">≈ {f.n(c.dry_mm)} mm</bdi>
                    </td>
                    <td>
                      <bdi dir="ltr">
                        {f.n(c.m3_median)} – {f.n(c.m3_dry)} m³
                      </bdi>
                    </td>
                  </Row>
                );
              })}
            </Table>
            <Meta>
              {L(`lc_irr_method_${irr.method}`, { pct: irr.hargreaves_pct })}{" "}
              {irr.et0_annual_mm ? L("lc_irr_et0", { mm: f.n(irr.et0_annual_mm) }) : ""}{" "}
              {L("lc_irr_caveat")}
            </Meta>
          </>
        ) : (
          <NotAssessed>{L("lc_irr_missing")}</NotAssessed>
        )}
        <p
          role="note"
          className="mt-5 flex gap-3 rounded-2xl border border-gold/40 bg-gold/[0.1] p-4 text-sm text-forest"
        >
          <AlertTriangle aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-gold" />
          <span>
            <strong>{L("lc_groundwater_title")}</strong> {L("lc_groundwater")}
          </span>
        </p>
      </Section>

      {/* 5. Environmental risks */}
      <Section n={5} title={L("lc_s_risks")}>
        <Table head={[L("lc_risk"), L("lc_level"), L("lc_method")]}>
          {risks.map(([code, lvl, c, params]) => (
            <Row key={code} th={L(`lc_risk_${code}`)}>
              <td>
                <span className="lc-level" data-level={lvl}>
                  {L(`lc_lvl_${lvl}`)}
                </span>
              </td>
              <td className="text-forest/70">
                {lvl === "na" && hasLabel(`lc_risk_${code}_method_na`)
                  ? L(`lc_risk_${code}_method_na`)
                  : L(`lc_risk_${code}_method`, params)}
                {c && (
                  <small className="text-forest/50">
                    {" "}
                    · {L("lc_data_conf")} : {L(`lc_conf_${c}`)}
                  </small>
                )}
              </td>
            </Row>
          ))}
        </Table>
        {fi && (
          <Meta>
            {L("lc_fire_label")}{" "}
            {Object.values(fi.by_year).some((y) => y.far > 0) && (
              <>
                {L("lc_fire_years", { far: fi.far_km })}{" "}
                <bdi dir="ltr">
                  {Object.entries(fi.by_year)
                    .filter(([, y]) => y.far > 0)
                    .map(
                      ([year, y]) =>
                        `${year}: ${y.far}${y.near ? ` (${y.near} ≤ ${fi.near_km} km)` : ""}`,
                    )
                    .join(" · ")}
                </bdi>
              </>
            )}
          </Meta>
        )}
      </Section>

      {/* 6. Agricultural potential */}
      <Section n={6} title={L("lc_s_potential")}>
        <Sub first>{L("lc_veg_title")}</Sub>
        {r.vegetation ? (
          <Vegetation veg={r.vegetation} f={f} />
        ) : (
          <NotAssessed>{L("lc_veg_missing")}</NotAssessed>
        )}

        <Sub>{L("lc_crop_classes")}</Sub>
        {Object.keys(r.crops).length > 0 ? (
          <>
            <Meta>{L("lc_classes_help")}</Meta>
            <Table head={["", L("rainfed"), L("irrigated")]}>
              {Object.entries(r.crops).map(([k, row]) => (
                <Row key={k} th={crop(k)}>
                  {(["rainfed", "irrigated"] as const).map((m) => {
                    const cell = row[m];
                    return (
                      <td key={m}>
                        {cell && (
                          <span className="inline-flex flex-wrap items-center gap-1.5">
                            <ClassBadge cls={cell.class} />
                            {cell.limiting && (
                              <small className="text-forest/55">{L(`lc_f_${cell.limiting}`)}</small>
                            )}
                          </span>
                        )}
                      </td>
                    );
                  })}
                </Row>
              ))}
            </Table>
            {r.rotations.length > 0 && (
              <>
                <Sub>{L("lc_rotations")}</Sub>
                <Meta>{L("lc_rotations_help")}</Meta>
                <ol className="mt-3 space-y-2">
                  {r.rotations.map((rot, i) => (
                    <li key={i} className="flex flex-wrap gap-2">
                      {rot.sequence.map((k, j) => (
                        <span
                          key={`${k}-${j}`}
                          className="ts-crop-chip text-sm"
                          data-family={meta?.crops[k]?.color}
                        >
                          <span className="font-mono text-[10px] text-forest/60 uppercase">
                            {L("season_label", { season: j + 1 })}
                          </span>
                          <strong>{crop(k)}</strong>
                        </span>
                      ))}
                    </li>
                  ))}
                </ol>
              </>
            )}
            <Button asChild variant="default" className="no-print mt-5 h-10 rounded-full px-5">
              <Link to="/planifier" search={{ city: data.location.id }}>
                <Sprout />
                {L("lc_to_planner")}
                <ArrowRight className="rtl:-scale-x-100" />
              </Link>
            </Button>
          </>
        ) : (
          <NotAssessed>{L("lc_no_climate")}</NotAssessed>
        )}
      </Section>

      {/* 7. What this screening cannot tell (always visible) */}
      <Section n={7} title={L("lc_s_cannot")}>
        <ul className="list-disc space-y-1.5 ps-5 text-sm leading-relaxed text-forest/75">
          {[
            "groundwater",
            "rights",
            "salinity",
            "title",
            "access",
            "market",
            "price",
            "permit",
            "micro",
          ].map((k) => (
            <li key={k}>{L(`lc_cannot_${k}`)}</li>
          ))}
        </ul>
      </Section>

      {/* 8. Checks before buying */}
      <Section n={8} title={L("lc_s_checks")}>
        <ul className="space-y-2 text-sm leading-relaxed text-forest/80">
          {["lab", "abh", "wells", "title", "visit", "onca"].map((k) => (
            <li key={k} className="flex gap-3">
              <span
                aria-hidden="true"
                className="mt-0.5 size-4 shrink-0 rounded border-2 border-primary/50"
              />
              {L(`lc_check_${k}`)}
            </li>
          ))}
        </ul>
      </Section>

      {/* 9. Sources and method */}
      <Section n={9} title={L("lc_s_sources")}>
        {meta?.land_check && (
          <Table head={[L("lc_dataset"), L("lc_resolution"), L("lc_license"), L("lc_date")]}>
            {meta.land_check.datasets.map((ds) => (
              <Row
                key={ds.key}
                th={
                  <a
                    href={ds.url}
                    target="_blank"
                    rel="noreferrer"
                    className="text-primary underline-offset-2 hover:underline"
                  >
                    {ds.name}
                  </a>
                }
              >
                <td>
                  <bdi dir="ltr">{ds.resolution}</bdi>
                </td>
                <td>{L(`lc_lic_${ds.license}`)}</td>
                <td>
                  <bdi dir="ltr">
                    {ds.key === "nasa_power"
                      ? `${cl.season_rain?.from ?? "–"}–${cl.season_rain?.to ?? "–"}`
                      : ds.key === "soilgrids"
                        ? (r.soil?.fetched_at ?? "–")
                        : "2026-11-14"}
                  </bdi>
                </td>
              </Row>
            ))}
          </Table>
        )}
        <p className="mt-4 text-sm leading-relaxed text-forest/75">
          {L("lc_method_text")}{" "}
          {meta?.land_check && (
            <a
              href={meta.land_check.framework_url}
              target="_blank"
              rel="noreferrer"
              className="text-primary hover:underline"
            >
              FAO (1976)
            </a>
          )}
        </p>
        <Meta>{L("lc_assumptions", { n: r.assumptions.length })}</Meta>
        <p className="mt-4 rounded-2xl bg-gold/[0.12] p-4 text-sm leading-relaxed text-forest">
          {L("lc_disclaimer")}
        </p>
      </Section>
    </article>
  );
}

// ------------------------------------------------------------------ building blocks

function confLevel(level: string) {
  return level === "high" ? "strong" : level === "medium" ? "evidence" : "none";
}

function Section({ n, title, children }: { n: number; title: string; children: ReactNode }) {
  return (
    <section className="ts-card print-plain p-6 sm:p-8" aria-labelledby={`lc-sec-${n}`}>
      <h2
        id={`lc-sec-${n}`}
        className="flex scroll-mt-28 items-baseline gap-3 text-2xl font-light tracking-tight text-forest"
      >
        <span className="font-mono text-sm text-primary">{String(n).padStart(2, "0")}</span>
        {title}
      </h2>
      <div className="mt-5">{children}</div>
    </section>
  );
}

function Sub({ children, first = false }: { children: ReactNode; first?: boolean }) {
  return (
    <h3 className={cn("mb-3 text-sm font-semibold tracking-tight text-forest", !first && "mt-7")}>
      {children}
    </h3>
  );
}

function Meta({ children }: { children: ReactNode }) {
  return <p className="mt-3 text-xs leading-relaxed text-forest/55">{children}</p>;
}

function NotAssessed({ children }: { children: ReactNode }) {
  const { label: L } = useLabels();
  return (
    <p className="rounded-2xl border border-dashed border-forest/20 bg-forest/[0.02] p-4 text-sm text-forest/65">
      <strong className="text-forest/80">{L("lc_not_assessed")}</strong> — {children}
    </p>
  );
}

function Table({ head, children }: { head?: string[]; children: ReactNode }) {
  return (
    <div className="-mx-2 overflow-x-auto px-2">
      <table className="lc-table w-full min-w-[520px] text-sm">
        {head && (
          <thead>
            <tr>
              {head.map((h, i) => (
                <th key={i} scope="col">
                  {h}
                </th>
              ))}
            </tr>
          </thead>
        )}
        <tbody>{children}</tbody>
      </table>
    </div>
  );
}

function Row({ th, children }: { th: ReactNode; children: ReactNode }) {
  return (
    <tr>
      <th scope="row">{th}</th>
      {children}
    </tr>
  );
}

function Help({ children }: { children: ReactNode }) {
  return <td className="text-xs leading-relaxed text-forest/60">{children}</td>;
}

function Stat({ title, value, meta }: { title: string; value: string; meta: ReactNode }) {
  return (
    <div className="rounded-2xl border border-forest/10 p-4">
      <p className="text-xs font-semibold text-forest/70">{title}</p>
      <p className="mt-2 text-2xl font-light text-forest tabular-nums">
        <bdi dir="ltr">{value}</bdi>
      </p>
      <p className="mt-1 text-xs text-forest/50">{meta}</p>
    </div>
  );
}
