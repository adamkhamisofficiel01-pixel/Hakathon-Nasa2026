import { useLabels } from "@/lib/api/queries";
import { curvePoints, makeFormat } from "./format";

/** The NDVI history fields both reports use (land check and real-estate screening). */
export interface NdviHistory {
  pattern: "evergreen" | "most" | "some" | "rare";
  clear_years: number;
  n_years: number;
  from: number;
  to: number;
  curve: Parameters<typeof curvePoints>[0];
  latest: Parameters<typeof curvePoints>[0];
}

/** NDVI chart, same geometry as the Blade SVG (median curve and latest season over Sep → Aug). */
export function Vegetation({ veg, f }: { veg: NdviHistory; f: ReturnType<typeof makeFormat> }) {
  const { label: L } = useLabels();
  const W = 600;
  const H = 180;
  const padL = 34;
  const padB = 22;
  const padT = 8;
  const x = (slot: number) => padL + (slot * (W - padL - 8)) / 22;
  const y = (v: number) => padT + (1 - Math.min(1, Math.max(0, v / 0.9))) * (H - padT - padB);
  const line = (c: Parameters<typeof curvePoints>[0]) =>
    curvePoints(c)
      .filter((p): p is [number, number] => p[1] !== null)
      .map(([s, v]) => `${x(s).toFixed(1)},${y(v).toFixed(1)}`)
      .join(" ");
  const months = L("lc_months").split(",");
  return (
    <>
      <p className="text-sm text-forest/75">
        {L(`lc_veg_pattern_${veg.pattern}`, { clear: veg.clear_years, n: veg.n_years })}
      </p>
      <figure className="mt-3" dir="ltr">
        <svg viewBox={`0 0 ${W} ${H}`} role="img" aria-label={L("lc_veg_title")} className="w-full">
          {[0, 0.3, 0.6, 0.9].map((g) => (
            <g key={g}>
              <line x1={padL} x2={W - 8} y1={y(g)} y2={y(g)} stroke="oklch(0.22 0.045 160 / 0.1)" />
              <text
                x={padL - 4}
                y={y(g) + 4}
                textAnchor="end"
                fontSize="10"
                fill="oklch(0.22 0.045 160 / 0.5)"
              >
                {f.n(g, 1)}
              </text>
            </g>
          ))}
          {months.map((m, i) =>
            i % 2 === 1 ? null : (
              <text
                key={m}
                x={x((i * 23) / 12 + 0.5)}
                y={H - 6}
                textAnchor="middle"
                fontSize="10"
                fill="oklch(0.22 0.045 160 / 0.5)"
              >
                {m}
              </text>
            ),
          )}
          <polyline
            points={line(veg.curve)}
            fill="none"
            stroke="oklch(0.57 0.1 145)"
            strokeWidth="2.5"
          />
          <polyline
            points={line(veg.latest)}
            fill="none"
            stroke="oklch(0.72 0.15 72)"
            strokeWidth="2"
            strokeDasharray="5 4"
          />
        </svg>
        <figcaption className="mt-2 text-xs text-forest/55">
          <span className="me-1 inline-block h-0.5 w-5 bg-primary align-middle" />{" "}
          {L("lc_veg_median", { from: veg.from, to: veg.to })}
          {" · "}
          <span className="me-1 inline-block h-0.5 w-5 border-t-2 border-dashed border-gold align-middle" />{" "}
          {L("lc_veg_latest", { year: `${veg.to - 1}–${veg.to}` })}
        </figcaption>
      </figure>
      <p className="mt-3 text-xs leading-relaxed text-forest/55">
        {L("lc_veg_method")} {L("lc_veg_hint")}
      </p>
    </>
  );
}
