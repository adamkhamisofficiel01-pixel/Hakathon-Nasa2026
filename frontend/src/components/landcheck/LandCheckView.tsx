import { useId, useState } from "react";
import { Loader2, ScanSearch } from "lucide-react";

import { ApiErrorPanel, LoadingLines } from "@/components/agri/ApiStates";
import { FieldRow, InputField } from "@/components/agri/fields";
import { MetaPending } from "@/components/agri/RequireMeta";
import { ToolPage } from "@/components/agri/ToolPage";
import { InvestHeader } from "@/components/invest/InvestNav";
import { FieldStep } from "@/components/planner/FieldStep";
import { StepCard } from "@/components/planner/StepCard";
import { Button } from "@/components/ui/button";
import { useLabels, useLandCheck } from "@/lib/api/queries";
import { useDocumentTitle, useI18n } from "@/lib/i18n";
import { usePageCity } from "@/lib/location/usePageCity";
import { cn } from "@/lib/utils";
import { LandCheckReport } from "./LandCheckReport";

export interface LandCheckSearch {
  city?: number | undefined;
  ha?: number | undefined;
  irrigated?: 0 | 1 | undefined;
  report?: 1 | undefined;
}

/**
 * Land check before buying (secondary tool, reached from the entrepreneur side of Explore): the place
 * (preset city or a field pin, shared with the planner), the area and the water plan → GET /api/v1/land-check.
 * Agricultural screening only: it never says "buy" or "don't buy".
 */
export function LandCheckView({
  search,
  navigate,
}: {
  search: LandCheckSearch;
  navigate: (s: LandCheckSearch, replace?: boolean) => void;
}) {
  const { t } = useI18n();
  const { label: L, ready, meta } = useLabels();
  useDocumentTitle(`${L("lc_title") || "Land check"} — TerraScope`);
  const { cityId, location } = usePageCity(search.city, (id) =>
    navigate({ ...search, city: id }, true),
  );

  const haId = useId();
  const [ha, setHa] = useState(String(search.ha ?? 1));
  const [irrigated, setIrrigated] = useState(search.irrigated === 1);
  const min = meta?.hectares.min ?? 0.1;
  const max = meta?.hectares.max ?? 1000;
  const haValue = Number(ha.replace(",", "."));
  const haValid = Number.isFinite(haValue) && haValue >= min && haValue <= max;

  const query =
    search.report && search.city && search.ha
      ? { city_id: search.city, ha: search.ha, irrigated: search.irrigated === 1 }
      : null;
  const report = useLandCheck(query);

  const run = () => {
    if (cityId === null || !haValid) return;
    navigate({ city: cityId, ha: haValue, irrigated: irrigated ? 1 : 0, report: 1 });
    window.scrollTo({ top: 0, behavior: "smooth" });
  };

  return (
    <ToolPage
      eyebrow={t.nav.explore}
      title={L("lc_title") || t.agri.landCheck}
      intro={L("lc_desc")}
      wide
      nav={<InvestHeader active="agri" cityId={cityId} />}
    >
      {!ready ? (
        <MetaPending />
      ) : query ? (
        report.isError ? (
          <div className="space-y-4">
            <ApiErrorPanel error={report.error} onRetry={() => void report.refetch()} />
            <Button
              type="button"
              variant="paper"
              className="h-10 px-4"
              onClick={() => navigate({ ...search, report: undefined })}
            >
              {L("back")}
            </Button>
          </div>
        ) : !report.data ? (
          <div aria-live="polite" className="space-y-4">
            <p className="flex items-center gap-2 text-sm text-forest/70">
              <Loader2 aria-hidden="true" className="size-4 animate-spin text-primary" />
              {L("lc_preparing")}
            </p>
            <LoadingLines lines={6} />
            <LoadingLines lines={4} />
          </div>
        ) : (
          <LandCheckReport data={report.data} onNew={() => navigate({ city: search.city })} />
        )
      ) : (
        <form
          className="space-y-6"
          onSubmit={(e) => {
            e.preventDefault();
            run();
          }}
        >
          <FieldStep
            cityId={cityId}
            location={location.data}
            onCity={(id) => navigate({ ...search, city: id }, true)}
            title={L("lc_step_place")}
            total={2}
          />
          {location.isError && (
            <ApiErrorPanel error={location.error} onRetry={() => void location.refetch()} />
          )}
          <StepCard n={2} total={2} title={L("lc_step_land")}>
            <div className="grid gap-6 sm:grid-cols-2">
              <FieldRow
                id={haId}
                label={L("lc_hectares")}
                error={ha !== "" && !haValid ? `${min} – ${max}` : undefined}
              >
                <InputField
                  id={haId}
                  type="number"
                  inputMode="decimal"
                  min={min}
                  max={max}
                  step={0.1}
                  required
                  value={ha}
                  onChange={(e) => setHa(e.target.value)}
                  aria-invalid={ha !== "" && !haValid}
                />
              </FieldRow>
              <fieldset className="space-y-2">
                <legend className="text-sm font-semibold tracking-tight text-forest">
                  {L("water_mode")}
                </legend>
                <div
                  role="radiogroup"
                  className="grid h-12 grid-cols-2 gap-1 rounded-2xl border border-forest/12 bg-paper p-1"
                >
                  {([false, true] as const).map((v) => (
                    <button
                      key={String(v)}
                      type="button"
                      role="radio"
                      aria-checked={irrigated === v}
                      onClick={() => setIrrigated(v)}
                      className={cn(
                        "rounded-xl px-2 text-sm font-medium transition-colors duration-300",
                        irrigated === v
                          ? "bg-primary text-ivory"
                          : "text-forest/65 hover:bg-primary/[0.08] hover:text-forest",
                      )}
                    >
                      {v ? L("lc_irrigation_planned") : L("rainfed")}
                    </button>
                  ))}
                </div>
              </fieldset>
            </div>
          </StepCard>
          <div className="flex justify-end">
            <Button
              type="submit"
              variant="hero"
              size="xl"
              disabled={cityId === null || !location.isSuccess || !haValid}
            >
              <ScanSearch className="relative" />
              <span className="relative">{L("lc_run")}</span>
            </Button>
          </div>
        </form>
      )}
    </ToolPage>
  );
}
