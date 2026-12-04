import { z } from "zod";

import type { PlanQuery } from "./endpoints";

/**
 * URL of a plan = its inputs, exactly as the Blade planner shares them (?city=…&texture=…&plan=1),
 * so a link from either app reopens the same plan. Invalid values are dropped, never guessed.
 */
const num = (min: number, max: number) =>
  z.coerce.number().min(min).max(max).optional().catch(undefined);
const str = z.string().min(1).max(40).optional().catch(undefined);
/** 1/0 like the Blade planner (?irrigated=1&plan=1), so links work in both apps; "true"/"false" are accepted too. */
const flag = z
  .union([
    z.literal("1"),
    z.literal("0"),
    z.literal(1),
    z.literal(0),
    z.boolean(),
    z.literal("true"),
    z.literal("false"),
  ])
  .transform((v): 0 | 1 => (v === true || v === 1 || v === "1" || v === "true" ? 1 : 0))
  .optional()
  .catch(undefined);

export const plannerSearchSchema = z.object({
  city: z.coerce.number().int().positive().optional().catch(undefined),
  texture: str,
  ph: num(3, 11),
  om: z.enum(["low", "medium", "high"]).optional().catch(undefined),
  om_pct: num(0, 20),
  soil_source: z.enum(["soilgrids", "farmer", "mixed", "none"]).optional().catch(undefined),
  last: str,
  before: str,
  irrigated: flag,
  w_soil: num(0, 100),
  w_water: num(0, 100),
  w_stability: num(0, 100),
  plan: flag,
});

export type PlannerSearch = z.infer<typeof plannerSearchSchema>;

export function validatePlannerSearch(search: Record<string, unknown>): PlannerSearch {
  return plannerSearchSchema.parse(search);
}

/** The API query of a shared URL (null when no city is chosen yet). */
export function planQueryFromSearch(s: PlannerSearch): PlanQuery | null {
  if (!s.city) return null;
  return {
    city_id: s.city,
    texture: s.texture,
    ph: s.ph,
    om: s.om_pct === undefined ? s.om : undefined,
    om_pct: s.om_pct,
    soil_source: s.soil_source,
    last: s.last,
    before: s.before,
    irrigated: s.irrigated === 1,
    w_soil: s.w_soil ?? 50,
    w_water: s.w_water ?? 50,
    w_stability: s.w_stability ?? 50,
  };
}

/** Search params of a plan, for navigate({ search }) and share links. */
export function searchFromPlanQuery(q: PlanQuery, showPlan: boolean): PlannerSearch {
  return {
    city: q.city_id,
    texture: q.texture,
    ph: q.ph,
    om: q.om,
    om_pct: q.om_pct,
    soil_source: q.soil_source,
    last: q.last,
    before: q.before,
    irrigated: q.irrigated ? 1 : 0,
    w_soil: q.w_soil,
    w_water: q.w_water,
    w_stability: q.w_stability,
    plan: showPlan ? 1 : undefined,
  };
}
