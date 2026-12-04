import { useId, useState } from "react";
import { Building2, Loader2 } from "lucide-react";

import { ApiErrorPanel, LoadingLines } from "@/components/agri/ApiStates";
import { FieldRow, InputField } from "@/components/agri/fields";
import { MetaPending } from "@/components/agri/RequireMeta";
import { ToolPage } from "@/components/agri/ToolPage";
import { Notice } from "@/components/explore/controls";
import { InvestHeader } from "@/components/invest/InvestNav";
import { FieldStep } from "@/components/planner/FieldStep";
import { StepCard } from "@/components/planner/StepCard";
import { Button } from "@/components/ui/button";
import { useLabels, useSiteScreening } from "@/lib/api/queries";
import { useDocumentTitle, useI18n } from "@/lib/i18n";
import { usePageCity } from "@/lib/location/usePageCity";
import { SiteScreeningReport } from "./SiteScreeningReport";

export interface RealEstateSearch {
  city?: number | undefined;
  ha?: number | undefined;
  report?: 1 | undefined;
}

/**
 * Real-estate path of the entrepreneur side: a preliminary environmental screening of a site before a
 * construction project (GET /api/v1/site-screening). Same place step as the other tools (preset city or a
 * map pin, shared location). It never certifies a site as safe or buildable and gives no score.
 */
export function RealEstateView({
  search,
  navigate,
}: {
  search: RealEstateSearch;
  navigate: (s: RealEstateSearch, replace?: boolean) => void;
}) {
  const { t } = useI18n();
  const s = t.screening;
  const { ready, meta } = useLabels();
  useDocumentTitle(`${s.title} — TerraScope`);
  const { cityId, location } = usePageCity(search.city, (id) =>
    navigate({ ...search, city: id }, true),
  );

  const haId = useId();
  const [ha, setHa] = useState(String(search.ha ?? 1));
  const min = meta?.hectares.min ?? 0.1;
  const max = meta?.hectares.max ?? 1000;
  const haValue = Number(ha.replace(",", "."));
  const haValid = Number.isFinite(haValue) && haValue >= min && haValue <= max;

  const query =
    search.report && search.city && search.ha ? { city_id: search.city, ha: search.ha } : null;
  const report = useSiteScreening(query);

  const run = () => {
    if (cityId === null || !haValid) return;
    navigate({ city: cityId, ha: haValue, report: 1 });
    window.scrollTo({ top: 0, behavior: "smooth" });
  };

  return (
    <ToolPage
      eyebrow={t.invest.realEstate.title}
      title={s.title}
      intro={s.desc}
      wide
      nav={<InvestHeader active="realEstate" cityId={cityId} />}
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
              {s.newSite}
            </Button>
          </div>
        ) : !report.data ? (
          <div aria-live="polite" className="space-y-4">
            <p className="flex items-center gap-2 text-sm text-forest/70">
              <Loader2 aria-hidden="true" className="size-4 animate-spin text-primary" />
              {s.running}
            </p>
            <LoadingLines lines={6} />
            <LoadingLines lines={4} />
          </div>
        ) : (
          <SiteScreeningReport data={report.data} onNew={() => navigate({ city: search.city })} />
        )
      ) : (
        <form
          className="space-y-6"
          onSubmit={(e) => {
            e.preventDefault();
            run();
          }}
        >
          <Notice icon={<Building2 className="size-4" />}>{s.certify}</Notice>
          <FieldStep
            cityId={cityId}
            location={location.data}
            onCity={(id) => navigate({ ...search, city: id }, true)}
            title={s.stepPlace}
            help={s.stepPlaceHelp}
            total={2}
          />
          {location.isError && (
            <ApiErrorPanel error={location.error} onRetry={() => void location.refetch()} />
          )}
          <StepCard n={2} total={2} title={s.stepLand}>
            <div className="max-w-sm">
              <FieldRow
                id={haId}
                label={s.area}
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
            </div>
          </StepCard>
          <div className="flex justify-end">
            <Button
              type="submit"
              variant="hero"
              size="xl"
              disabled={cityId === null || !location.isSuccess || !haValid}
            >
              <Building2 className="relative" />
              <span className="relative">{s.run}</span>
            </Button>
          </div>
        </form>
      )}
    </ToolPage>
  );
}
