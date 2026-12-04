import { z } from "zod";

/**
 * Runtime contracts of the TERRA SCOPE Laravel API v1 (terra-scope-backend/routes/api.php).
 * Shapes follow the live responses recorded in API_INVENTORY.md; unknown extra keys are dropped.
 * Every sentence in these payloads is already written by the server in the requested language.
 */

export const confidenceSchema = z.enum(["strong", "evidence", "none"]);
export type TrendConfidence = z.infer<typeof confidenceSchema>;

const labelValue = z.union([z.string(), z.array(z.string())]);

// ------------------------------------------------------------------ meta

export const cropInfoSchema = z.object({
  name: z.string(),
  family: z.string(),
  family_name: z.string(),
  color: z.string(),
  irrigated_only: z.boolean(),
  calendar: z.string().nullable(),
});
export type CropInfo = z.infer<typeof cropInfoSchema>;

export const metaSchema = z.object({
  locale: z.string(),
  locales: z.array(z.string()),
  locale_fallbacks: z.record(z.string()),
  textures: z.array(z.object({ key: z.string(), group: z.string(), label: z.string() })),
  organic_matter: z.object({
    classes: z.array(z.object({ key: z.enum(["low", "medium", "high"]), label: z.string() })),
    low_below_pct: z.number(),
    high_above_pct: z.number(),
  }),
  ph: z.object({ min: z.number(), max: z.number() }),
  om_pct: z.object({ min: z.number(), max: z.number() }),
  weights: z.object({
    default: z.number(),
    min: z.number(),
    max: z.number(),
    keys: z.array(z.string()),
  }),
  bounds: z.object({
    lat_min: z.number(),
    lat_max: z.number(),
    lon_min: z.number(),
    lon_max: z.number(),
  }),
  grid: z.object({ lat_step: z.number(), lon_step: z.number() }),
  hectares: z.object({ min: z.number(), max: z.number() }),
  /** Land check "Sources and method" table (config/land_check.php). */
  land_check: z
    .object({
      datasets: z.array(
        z.object({
          key: z.string(),
          name: z.string(),
          url: z.string(),
          resolution: z.string(),
          license: z.string(),
        }),
      ),
      framework_url: z.string(),
    })
    .optional(),
  baseline: z.object({ from: z.number(), to: z.number() }),
  seasons: z.array(z.string()),
  crops: z.record(cropInfoSchema),
  labels: z.record(labelValue),
});
export type Meta = z.infer<typeof metaSchema>;

// ------------------------------------------------------------------ locations

export const citySchema = z.object({
  id: z.number(),
  name: z.string(),
  name_fr: z.string(),
  name_ar: z.string().nullable(),
  region: z.string().nullable(),
  lat: z.number(),
  lon: z.number(),
  has_climate: z.boolean(),
  has_soil: z.boolean(),
});
export type City = z.infer<typeof citySchema>;
export const citiesSchema = z.object({ cities: z.array(citySchema) });

export const soilSchema = z.object({
  texture: z.string(),
  texture_group: z.string(),
  clay: z.number().nullable(),
  sand: z.number().nullable(),
  silt: z.number().nullable(),
  ph: z.number().nullable(),
  soc: z.number().nullable(),
  nitrogen: z.number().nullable(),
  organic_matter: z.enum(["low", "medium", "high"]).nullable(),
  om_percent: z.number().nullable(),
  sample: z.object({ lat: z.number().nullable(), lon: z.number().nullable() }),
  source: z.string(),
  fetched_at: z.string().nullable(),
});
export type Soil = z.infer<typeof soilSchema>;

export const locationSchema = z.object({
  city: z.object({
    id: z.number(),
    name: z.string(),
    lat: z.number(),
    lon: z.number(),
    is_preset: z.boolean(),
  }),
  soil: soilSchema.nullable(),
  fallback: z.object({ notice: z.string() }).nullable(),
});
export type LocationPayload = z.infer<typeof locationSchema>;

// ------------------------------------------------------------------ planner

const criteriaSchema = z.object({
  soil: z.number(),
  water: z.number(),
  resilience: z.number(),
  stability: z.number(),
});
export type Criteria = z.infer<typeof criteriaSchema>;

export const rotationSchema = z.object({
  rank: z.number(),
  sequence: z.array(z.string()),
  score: z.number(),
  criteria: criteriaSchema,
  scenarios: z.object({ dry: z.number(), normal: z.number(), hot: z.number() }),
  range: z.tuple([z.number(), z.number()]),
  explanation: z.array(z.string()),
  water: z.array(z.string().nullable()),
  carryover: z.array(z.string()),
  confidence: z.object({
    level: z.enum(["high", "medium", "low"]),
    label: z.string(),
    text: z.string(),
    assumptions: z.array(z.string()),
  }),
});
export type Rotation = z.infer<typeof rotationSchema>;

export const climateShiftSchema = z.object({
  title: z.string(),
  recent: z.string(),
  baseline: z.string().nullable(),
  slope: z.number().nullable(),
  trend: z.string(),
  confidence: confidenceSchema,
  confidence_label: z.string(),
  recent_value: z.number(),
  baseline_value: z.number().nullable(),
});
export type ClimateShift = z.infer<typeof climateShiftSchema>;

export const planSchema = z.object({
  city: locationSchema.shape.city,
  seasons: z.array(z.string()),
  inputs: z.object({
    texture: z.string().nullable(),
    ph: z.number().nullable(),
    organic_matter: z.string().nullable(),
    soil_source: z.string(),
    history: z.array(z.string().nullable()),
    irrigated: z.boolean(),
    weights: z.object({ soil: z.number(), water: z.number(), stability: z.number() }),
  }),
  crops: z.record(cropInfoSchema),
  rotations: z.array(rotationSchema),
  why_not: z.record(z.object({ name: z.string(), text: z.string() })),
  rejected: z.object({
    count: z.number(),
    items: z.array(z.object({ s: z.array(z.string()), r: z.array(z.number()) })),
    reasons: z.array(z.string()),
  }),
  accepted_count: z.number(),
  climate: z.object({
    season_rain: climateShiftSchema.optional(),
    spring_heat_days: climateShiftSchema.optional(),
    frost_days: climateShiftSchema.optional(),
  }),
  caveat: z.string(),
});
export type Plan = z.infer<typeof planSchema>;

// ------------------------------------------------------------------ climate

const pointSchema = z.object({ year: z.number(), value: z.number() });
export type YearValue = z.infer<typeof pointSchema>;

export const trendSeriesSchema = z.object({
  unit: z.string(),
  series: z.array(pointSchema),
  anomalies: z.array(pointSchema),
  baseline_mean: z.number().nullable(),
  slope_per_year: z.number().nullable(),
  intercept: z.number().nullable(),
  slope_per_decade: z.number().nullable(),
  pct_per_decade: z.number().nullable(),
  p_value: z.number().nullable(),
  mk_z: z.number(),
  confidence: confidenceSchema,
  confidence_label: z.string(),
  sentence: z.string(),
});
export type TrendSeries = z.infer<typeof trendSeriesSchema>;

export const indicatorSeriesSchema = trendSeriesSchema.extend({
  recent_mean: z.number(),
  recent_from: z.number(),
  recent_to: z.number(),
});
export type IndicatorSeries = z.infer<typeof indicatorSeriesSchema>;

export const trendSchema = z.object({
  city: z.object({ id: z.number(), name: z.string() }),
  period: z.object({ from: z.number(), to: z.number() }),
  baseline: z.object({ from: z.number(), to: z.number() }),
  temperature: trendSeriesSchema,
  precipitation: trendSeriesSchema,
  indicators: z
    .object({
      hot_days: indicatorSeriesSchema.optional(),
      dry_days: indicatorSeriesSchema.optional(),
      max_dry_spell: indicatorSeriesSchema.optional(),
    })
    .nullable(),
  caveat: z.string(),
  source: z.string(),
  updated: z.string().nullable(),
});
export type Trend = z.infer<typeof trendSchema>;

export const trendMapSchema = z.object({
  cities: z.array(
    z.object({
      id: z.number(),
      name: z.string(),
      region: z.string().nullable(),
      lat: z.number(),
      lon: z.number(),
      period: z.object({ from: z.number(), to: z.number() }).nullable(),
      temperature: z
        .object({ slope_per_decade: z.number(), p_value: z.number(), confidence: confidenceSchema })
        .nullable(),
      precipitation: z
        .object({
          pct_per_decade: z.number().nullable(),
          slope_per_decade: z.number(),
          p_value: z.number(),
          confidence: confidenceSchema,
        })
        .nullable(),
    }),
  ),
  source: z.string(),
});
export type TrendMap = z.infer<typeof trendMapSchema>;
export type TrendMapCity = TrendMap["cities"][number];

// ------------------------------------------------------------------ land check

/** FAO (1976) suitability classes, best to worst. */
export const suitabilitySchema = z.enum(["S1", "S2", "S3", "N"]);
export type Suitability = z.infer<typeof suitabilitySchema>;

const seasonIndicatorSchema = z.object({
  n: z.number(),
  from: z.number(),
  to: z.number(),
  median: z.number(),
  p20: z.number(),
  p80: z.number(),
  recent_mean: z.number(),
  recent_from: z.number(),
  recent_to: z.number(),
  baseline_mean: z.number().nullable(),
  slope_per_decade: z.number().nullable(),
  confidence: confidenceSchema,
});

const cropModeSchema = z
  .object({
    class: suitabilitySchema,
    limiting: z.string().nullable(),
    factors: z.record(suitabilitySchema.nullable()),
  })
  .nullable();

/** NDVI curves come as lists or as {slot: value} objects (PHP arrays with gaps). */
const ndviCurveSchema = z.union([z.array(z.number().nullable()), z.record(z.number().nullable())]);

export const landCheckReportSchema = z.object({
  mode: z.enum(["rainfed", "irrigated"]),
  hectares: z.number(),
  summary: z.object({
    class: suitabilitySchema.nullable(),
    crop: z.string().nullable(),
    limiting: z.string().nullable(),
    opportunities: z.array(z.object({ code: z.string(), crops: z.array(z.string()).optional() })),
    confidence: z.object({
      level: z.enum(["high", "medium", "low"]),
      reasons: z.array(
        z.object({
          code: z.string(),
          n: z.number().optional(),
          km: z.number().optional(),
          pct: z.number().optional(),
          sources: z.array(z.string()).optional(),
        }),
      ),
    }),
  }),
  soil: z
    .object({
      texture: z.string(),
      texture_group: z.string(),
      clay: z.number().nullable(),
      sand: z.number().nullable(),
      silt: z.number().nullable(),
      ph: z.number().nullable(),
      soc: z.number().nullable(),
      om_percent: z.number().nullable(),
      organic_matter: z.string().nullable(),
      nitrogen: z.number().nullable(),
      k_factor: z.number().nullable(),
      ph_band: z.string().nullable(),
      sample: z.object({ lat: z.number().nullable(), lon: z.number().nullable() }),
      fetched_at: z.string().nullable(),
    })
    .nullable(),
  terrain: z
    .object({
      elevation: z.number().nullable(),
      slope_pct: z.number(),
      sample: z.object({ lat: z.number(), lon: z.number() }),
      class: suitabilitySchema,
    })
    .nullable(),
  fire: z
    .object({
      near_km: z.number(),
      far_km: z.number(),
      years_near: z.number(),
      years_far: z.number(),
      years_covered: z.number(),
      from: z.number(),
      to: z.number(),
      by_year: z.record(z.object({ near: z.number(), far: z.number() })),
      level: z.enum(["low", "moderate", "high"]),
    })
    .nullable(),
  vegetation: z
    .object({
      n_years: z.number(),
      clear_years: z.number(),
      from: z.number(),
      to: z.number(),
      pattern: z.enum(["evergreen", "most", "some", "rare"]),
      curve: ndviCurveSchema,
      latest: ndviCurveSchema,
    })
    .nullable(),
  erosion: z
    .object({ level: z.enum(["low", "moderate", "high"]), k: z.number(), slope_pct: z.number() })
    .nullable(),
  climate: z.object({
    temperature: z
      .object({
        baseline_mean: z.number().nullable(),
        recent_mean: z.number(),
        recent_from: z.number(),
        recent_to: z.number(),
        slope_per_decade: z.number().nullable(),
        confidence: confidenceSchema,
      })
      .nullable(),
    season_rain: seasonIndicatorSchema.nullable(),
    spring_heat_days: seasonIndicatorSchema.nullable(),
    frost_days: seasonIndicatorSchema.nullable(),
  }),
  water: z.object({
    drought: z
      .object({
        median_mm: z.number(),
        threshold_mm: z.number(),
        baseline_pct: z.number(),
        recent_pct: z.number(),
        recent_from: z.number(),
        recent_to: z.number(),
        drought_years: z.array(z.number()),
        class: suitabilitySchema.nullable(),
      })
      .nullable(),
    wetness: seasonIndicatorSchema.nullable(),
    irrigation: z
      .object({
        crops: z.record(
          z.object({
            median_mm: z.number(),
            dry_mm: z.number(),
            m3_median: z.number(),
            m3_dry: z.number(),
          }),
        ),
        method: z.string(),
        hargreaves_pct: z.number(),
        et0_annual_mm: z.number().nullable(),
      })
      .nullable(),
    heavy_rain: z
      .object({
        mm: z.number(),
        median: z.number(),
        recent_mean: z.number(),
        max: z.number(),
        level: z.enum(["low", "moderate", "high"]),
      })
      .nullable(),
  }),
  crops: z.record(z.object({ rainfed: cropModeSchema, irrigated: cropModeSchema })),
  rotations: z.array(
    z.object({
      sequence: z.array(z.string()),
      score: z.number(),
      confidence: z.string().nullable(),
    }),
  ),
  not_assessed: z.array(z.string()),
  assumptions: z.array(z.string()),
});
export type LandCheckReport = z.infer<typeof landCheckReportSchema>;

export const landCheckSchema = z.object({
  location: z.object({
    id: z.number(),
    name: z.string(),
    lat: z.number(),
    lon: z.number(),
    is_preset: z.boolean(),
    nearest_preset: z.string().nullable(),
    distance_km: z.number().nullable(),
  }),
  query: z.object({ city_id: z.number(), ha: z.number(), irrigated: z.number() }),
  report: landCheckReportSchema,
  labels: z.object({ class: z.string(), limiting: z.string().nullable(), confidence: z.string() }),
});
export type LandCheck = z.infer<typeof landCheckSchema>;

// ------------------------------------------------------------------ real-estate site screening

const levelSchema = z.enum(["low", "moderate", "high"]);
const samplePointSchema = z.object({ lat: z.number().nullable(), lon: z.number().nullable() });

/** What each indicator rests on: measured, modeled or derived (computed from other data). */
export const dataNatureSchema = z.enum(["measured", "modeled", "derived"]);

const provenanceSchema = z.object({
  source: z.string(),
  nature: dataNatureSchema,
  derived: z.string().nullable(),
  resolution: z.string(),
});

/**
 * GET /api/v1/site-screening: preliminary environmental screening before a construction project.
 * Composition of stored data only; never a score or a "safe" verdict. Missing data is null and listed
 * in `not_assessed`, together with the topics TERRA SCOPE has no dataset for (flood hazard, seismic, …).
 */
export const siteScreeningSchema = z.object({
  location: z.object({
    id: z.number(),
    name: z.string(),
    region: z.string().nullable(),
    lat: z.number(),
    lon: z.number(),
    is_preset: z.boolean(),
    nearest_preset: z.string().nullable(),
    climate_cell: z.object({ lat_step: z.number(), lon_step: z.number() }),
  }),
  query: z.object({ city_id: z.number(), ha: z.number() }),
  terrain: z
    .object({
      elevation: z.number().nullable(),
      slope_pct: z.number(),
      sample: samplePointSchema,
      source: z.string().nullable(),
      fetched_at: z.string().nullable(),
    })
    .nullable(),
  soil: z
    .object({
      texture: z.string(),
      texture_group: z.string(),
      clay: z.number().nullable(),
      sand: z.number().nullable(),
      silt: z.number().nullable(),
      ph: z.number().nullable(),
      soc: z.number().nullable(),
      k_factor: z.number().nullable(),
      sample: samplePointSchema,
      fetched_at: z.string().nullable(),
    })
    .nullable(),
  heavy_rain: z
    .object({
      mm: z.number(),
      median: z.number(),
      max: z.number(),
      recent_mean: z.number(),
      from: z.number(),
      to: z.number(),
      level: levelSchema,
    })
    .nullable(),
  erosion: z
    .object({
      level: levelSchema,
      k: z.number(),
      slope_pct: z.number(),
      k_class: z.string().nullable(),
    })
    .nullable(),
  vegetation: z
    .object({
      n_years: z.number(),
      clear_years: z.number(),
      from: z.number(),
      to: z.number(),
      pattern: z.enum(["evergreen", "most", "some", "rare"]),
      curve: ndviCurveSchema,
      latest: ndviCurveSchema,
    })
    .nullable(),
  fire: z
    .object({
      near_km: z.number(),
      far_km: z.number(),
      years_near: z.number(),
      years_far: z.number(),
      years_covered: z.number(),
      from: z.number(),
      to: z.number(),
      level: levelSchema,
    })
    .nullable(),
  temperature: z
    .object({
      baseline_mean: z.number().nullable(),
      recent_mean: z.number(),
      recent_from: z.number(),
      recent_to: z.number(),
      slope_per_decade: z.number().nullable(),
      confidence: confidenceSchema,
    })
    .nullable(),
  observations: z.array(
    z.object({
      code: z.string(),
      elevation: z.number().nullable().optional(),
      slope_pct: z.number().optional(),
      texture: z.string().optional(),
      median: z.number().optional(),
      max: z.number().optional(),
      mm: z.number().optional(),
      clear: z.number().optional(),
      n: z.number().optional(),
      slope: z.number().nullable().optional(),
      years_near: z.number().optional(),
      years: z.number().optional(),
    }),
  ),
  concerns: z.array(z.object({ code: z.string(), level: levelSchema.optional() })),
  not_assessed: z.array(
    z.object({ code: z.string(), reason: z.enum(["no_dataset", "missing_data"]) }),
  ),
  provenance: z.object({
    terrain: provenanceSchema,
    soil: provenanceSchema,
    heavy_rain: provenanceSchema,
    temperature: provenanceSchema,
    vegetation: provenanceSchema,
    fire: provenanceSchema,
    erosion: provenanceSchema,
  }),
});
export type SiteScreening = z.infer<typeof siteScreeningSchema>;
