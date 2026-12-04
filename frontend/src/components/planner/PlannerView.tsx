import { useEffect, useRef, useState } from "react";
import { Loader2, Sprout } from "lucide-react";

import { ApiErrorPanel, LoadingLines } from "@/components/agri/ApiStates";
import { MetaPending } from "@/components/agri/RequireMeta";
import { ToolPage } from "@/components/agri/ToolPage";
import { Button } from "@/components/ui/button";
import { planQueryFromSearch, searchFromPlanQuery, type PlannerSearch } from "@/lib/api/planSearch";
import { useLabels, usePlan } from "@/lib/api/queries";
import { useDocumentTitle, useI18n } from "@/lib/i18n";
import { usePageCity } from "@/lib/location/usePageCity";
import { FieldStep } from "./FieldStep";
import { defaultForm, formFromSearch, toPlanQuery, withSoil, type PlannerForm } from "./formState";
import { HistoryStep } from "./HistoryStep";
import { PlanResults } from "./PlanResults";
import { SoilStep } from "./SoilStep";

export interface PlannerViewProps {
  search: PlannerSearch;
  navigate: (search: PlannerSearch, replace?: boolean) => void;
}

/**
 * Crop Rotation Planner. The URL holds the plan (same parameters as the Blade planner), so a plan can be shared
 * and reopened; `plan=1` shows the results of GET /api/v1/plan, otherwise the three-step form.
 */
export function PlannerView({ search, navigate }: PlannerViewProps) {
  const { t } = useI18n();
  const { label, ready } = useLabels();
  useDocumentTitle(`${label("planner_title") || t.nav.planner} — TerraScope`);

  const { cityId, location } = usePageCity(search.city, (id) =>
    navigate({ ...search, city: id }, true),
  );
  const soil = location.data?.soil ?? null;

  // Form: restored from a shared plan, otherwise pre-filled from the place's SoilGrids profile.
  const [form, setForm] = useState<PlannerForm>(() =>
    search.plan ? formFromSearch(search) : defaultForm(),
  );
  const prefilledFor = useRef<number | null>(search.plan && search.city ? search.city : null);
  useEffect(() => {
    if (!location.data || cityId === null || prefilledFor.current === cityId) return;
    prefilledFor.current = cityId;
    setForm((f) => withSoil(f, location.data?.soil ?? null));
  }, [location.data, cityId]);

  const planQuery = search.plan ? planQueryFromSearch(search) : null;
  const plan = usePlan(planQuery);

  const showResults = Boolean(search.plan && planQuery);
  const canPlan = cityId !== null && location.isSuccess && !location.isFetching;

  const submit = () => {
    if (cityId === null) return;
    navigate(searchFromPlanQuery(toPlanQuery(cityId, form, soil !== null), true));
    window.scrollTo({ top: 0, behavior: "smooth" });
  };

  const edit = () => {
    navigate({ ...search, plan: undefined });
  };

  return (
    <ToolPage
      eyebrow={t.nav.planner}
      title={label("planner_title") || t.nav.planner}
      intro={label("planner_desc")}
      wide
    >
      {!ready ? (
        <MetaPending />
      ) : showResults ? (
        plan.isError ? (
          <div className="space-y-4">
            <ApiErrorPanel error={plan.error} onRetry={() => void plan.refetch()} />
            <Button type="button" variant="paper" className="h-10 px-4" onClick={edit}>
              {label("back")}
            </Button>
          </div>
        ) : !plan.data ? (
          <div aria-live="polite" className="space-y-4">
            <p className="flex items-center gap-2 text-sm text-forest/70">
              <Loader2 aria-hidden="true" className="size-4 animate-spin text-primary" />
              {label("planning")}
            </p>
            <div className="grid gap-5 lg:grid-cols-3">
              <LoadingLines lines={6} />
              <LoadingLines lines={6} />
              <LoadingLines lines={6} />
            </div>
          </div>
        ) : (
          <PlanResults plan={plan.data} onEdit={edit} />
        )
      ) : (
        <form
          className="space-y-6"
          onSubmit={(e) => {
            e.preventDefault();
            submit();
          }}
        >
          <FieldStep
            cityId={cityId}
            location={location.data}
            onCity={(id) => navigate({ city: id }, true)}
          />
          {location.isError && (
            <ApiErrorPanel error={location.error} onRetry={() => void location.refetch()} />
          )}
          {cityId !== null && location.data && (
            <>
              <SoilStep form={form} setForm={setForm} soil={soil} />
              <HistoryStep form={form} setForm={setForm} />
            </>
          )}
          <div className="flex justify-end">
            <Button type="submit" variant="hero" size="xl" disabled={!canPlan}>
              <Sprout className="relative" />
              <span className="relative">{label("plan_btn")}</span>
            </Button>
          </div>
        </form>
      )}
    </ToolPage>
  );
}
