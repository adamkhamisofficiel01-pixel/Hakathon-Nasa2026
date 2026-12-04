import { useId } from "react";

import { useCities, useLabels } from "@/lib/api/queries";
import { ApiErrorPanel, LoadingLines } from "./ApiStates";
import { FieldRow, SelectField } from "./fields";

/**
 * Nearest preset city (22 Moroccan locations from GET /api/v1/cities). A farmer's own field (not a preset)
 * is shown as an extra option so the select always reflects the current place.
 */
export function CityPicker({
  value,
  onChange,
  extraOption,
  label,
}: {
  value: number | null;
  onChange: (city: { id: number; name: string; lat: number; lon: number }) => void;
  /** The current non-preset field, if any. */
  extraOption?: { id: number; name: string } | null;
  label?: string;
}) {
  const id = useId();
  const { label: L } = useLabels();
  const cities = useCities();

  if (cities.isError)
    return <ApiErrorPanel error={cities.error} onRetry={() => void cities.refetch()} />;
  if (!cities.data) return <LoadingLines lines={2} />;

  const list = cities.data.cities;
  return (
    <FieldRow id={id} label={label ?? L("pick_city")}>
      <SelectField
        id={id}
        value={value ?? ""}
        onChange={(e) => {
          const next = list.find((c) => c.id === Number(e.target.value));
          if (next) onChange({ id: next.id, name: next.name, lat: next.lat, lon: next.lon });
        }}
      >
        <option value="" disabled>
          {L("pick_city_none")}
        </option>
        {extraOption && !list.some((c) => c.id === extraOption.id) && (
          <option value={extraOption.id}>{extraOption.name}</option>
        )}
        {list.map((c) => (
          <option key={c.id} value={c.id}>
            {c.name}
            {c.region ? ` · ${c.region}` : ""}
          </option>
        ))}
      </SelectField>
    </FieldRow>
  );
}
