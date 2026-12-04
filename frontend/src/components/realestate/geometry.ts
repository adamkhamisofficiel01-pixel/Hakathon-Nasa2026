/** Grid steps (degrees) of the NASA POWER cell the climate figures describe. */
export interface CellSteps {
  lat_step: number;
  lon_step: number;
}

/** Same snapping as the backend (FieldLocator::snap): the centre of the POWER cell containing the site. */
export function climateCell(lat: number, lon: number, cell: CellSteps) {
  const cLat = Math.round(lat / cell.lat_step) * cell.lat_step;
  const cLon = Math.round(lon / cell.lon_step) * cell.lon_step;
  return {
    south: cLat - cell.lat_step / 2,
    north: cLat + cell.lat_step / 2,
    west: cLon - cell.lon_step / 2,
    east: cLon + cell.lon_step / 2,
  };
}

/** Radius (m) of a circle with the plot's area. */
export function footprintRadius(hectares: number) {
  return Math.sqrt((hectares * 10_000) / Math.PI);
}
