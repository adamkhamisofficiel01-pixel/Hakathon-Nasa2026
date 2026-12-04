import type { PlanQuery } from "@/lib/api/endpoints";
import type { PlannerSearch } from "@/lib/api/planSearch";
import type { Soil } from "@/lib/api/schemas";

/**
 * Planner form state and the API query it produces. The rules mirror the Blade planner
 * (terra-scope-backend/public/js/planner.js) so both send the same inputs for the same choices:
 * - a lab pH replaces the slider; a lab organic-matter % is sent as om_pct (the server derives the class);
 * - soil_source: none (no texture and no pH), farmer (no SoilGrids profile), mixed (a SoilGrids value was
 *   edited or a lab % given), soilgrids (untouched prefill).
 */
export type OmClass = "low" | "medium" | "high";

export interface PlannerForm {
  texture: string;
  phKnown: boolean;
  ph: number;
  om: OmClass | "";
  labPh: string;
  labOm: string;
  last: string;
  before: string;
  irrigated: boolean;
  w_soil: number;
  w_water: number;
  w_stability: number;
  /** Fields the farmer changed after the SoilGrids prefill. */
  edited: { texture: boolean; ph: boolean; om: boolean };
}

export const PH_SLIDER = { min: 4.5, max: 9.5, step: 0.1, default: 7.8 } as const;
export const WEIGHT_STEP = 10;

export function defaultForm(): PlannerForm {
  return {
    texture: "",
    phKnown: false,
    ph: PH_SLIDER.default,
    om: "",
    labPh: "",
    labOm: "",
    last: "durum_wheat", // same default as the Blade form
    before: "",
    irrigated: false,
    w_soil: 50,
    w_water: 50,
    w_stability: 50,
    edited: { texture: false, ph: false, om: false },
  };
}

/** Prefill from the stored SoilGrids profile (keeps the history and priorities). */
export function withSoil(form: PlannerForm, soil: Soil | null): PlannerForm {
  return {
    ...form,
    texture: soil?.texture ?? "",
    phKnown: soil?.ph != null,
    ph: soil?.ph ?? PH_SLIDER.default,
    om: soil?.organic_matter ?? "",
    labPh: "",
    labOm: "",
    edited: { texture: false, ph: false, om: false },
  };
}

/** Restore a shared plan URL exactly as it was sent. */
export function formFromSearch(s: PlannerSearch): PlannerForm {
  const f = defaultForm();
  return {
    ...f,
    texture: s.texture ?? "",
    phKnown: s.ph !== undefined,
    ph: s.ph !== undefined ? clamp(s.ph, PH_SLIDER.min, PH_SLIDER.max) : f.ph,
    labPh: s.ph !== undefined && (s.ph < PH_SLIDER.min || s.ph > PH_SLIDER.max) ? String(s.ph) : "",
    om: s.om ?? "",
    labOm: s.om_pct !== undefined ? String(s.om_pct) : "",
    last: s.last ?? "",
    before: s.before ?? "",
    irrigated: s.irrigated === 1,
    w_soil: s.w_soil ?? 50,
    w_water: s.w_water ?? 50,
    w_stability: s.w_stability ?? 50,
    // A shared plan carries its own soil_source; treat its values as the farmer's.
    edited: { texture: true, ph: true, om: true },
  };
}

export function soilSource(
  form: PlannerForm,
  hasGrid: boolean,
): NonNullable<PlanQuery["soil_source"]> {
  const anyValue = form.texture !== "" || form.phKnown || form.labPh !== "";
  if (!anyValue) return "none";
  if (!hasGrid) return "farmer";
  const edited =
    form.edited.texture ||
    form.edited.ph ||
    form.edited.om ||
    form.labPh !== "" ||
    form.labOm !== "";
  return edited ? "mixed" : "soilgrids";
}

function num(v: string): number | undefined {
  if (v.trim() === "") return undefined;
  const n = Number(v.replace(",", "."));
  return Number.isFinite(n) ? n : undefined;
}

export function toPlanQuery(cityId: number, form: PlannerForm, hasGrid: boolean): PlanQuery {
  const labPh = num(form.labPh);
  const labOm = num(form.labOm);
  return {
    city_id: cityId,
    texture: form.texture || undefined,
    ph: labPh ?? (form.phKnown ? Math.round(form.ph * 10) / 10 : undefined),
    om: form.om || undefined,
    om_pct: labOm,
    soil_source: soilSource(form, hasGrid),
    last: form.last || undefined,
    before: form.before || undefined,
    irrigated: form.irrigated,
    w_soil: form.w_soil,
    w_water: form.w_water,
    w_stability: form.w_stability,
  };
}

export function clamp(v: number, min: number, max: number) {
  return Math.min(max, Math.max(min, v));
}
