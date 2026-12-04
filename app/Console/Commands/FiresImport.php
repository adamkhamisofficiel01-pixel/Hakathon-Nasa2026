<?php

namespace App\Console\Commands;

use App\Services\FieldLocator;
use App\Services\FireHistoryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Imports NASA FIRMS Archive Download CSV files (https://firms.modaps.eosdis.nasa.gov/download/) into
 * `fire_detections`. A teammate requests the files for Morocco (VIIRS S-NPP 375 m, 2012 → last full year; MODIS C6.1
 * for 2001–2011 if wanted) and places them in storage/app/firms/. FIRMS is never called by the app.
 *
 * Kept: points inside the Morocco box, archive `type` 0 (presumed vegetation fire; volcano, static land sources such as
 * gas flares, and offshore are skipped) and not low confidence (VIIRS "l", MODIS < land_check.fire.modis_min_confidence).
 * Re-importing a file adds nothing twice (unique key).
 */
class FiresImport extends Command
{
    protected $signature = 'fires:import
        {path? : A FIRMS CSV file or a folder of them (default: storage/app/firms)}';

    protected $description = 'Import NASA FIRMS archive CSV files (VIIRS / MODIS active fire detections) for the land check';

    private const REQUIRED = ['latitude', 'longitude', 'acq_date', 'acq_time', 'confidence'];

    public function handle(): int
    {
        $path = $this->argument('path') ?? storage_path('app/firms');
        $files = is_dir($path) ? (glob(rtrim($path, '/\\') . DIRECTORY_SEPARATOR . '*.csv') ?: []) : (is_file($path) ? [$path] : []);
        if (! $files) {
            $this->error("No FIRMS CSV file found at {$path}. Download the archive for Morocco from https://firms.modaps.eosdis.nasa.gov/download/ and place the CSV files there.");

            return self::FAILURE;
        }

        $b = FieldLocator::BOUNDS;
        $total = $kept = 0;
        foreach ($files as $file) {
            $fh = fopen($file, 'r');
            $header = array_map(fn ($h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\xEF\xBB\xBF")), fgetcsv($fh, escape: '\\') ?: []);
            if (array_diff(self::REQUIRED, $header)) {
                fclose($fh);
                $this->error(sprintf('  %s: not a FIRMS CSV (missing %s)', basename($file), implode(', ', array_diff(self::REQUIRED, $header))));

                return self::FAILURE;
            }
            $col = array_flip($header);
            $rows = [];
            $fileTotal = $fileKept = 0;
            $now = now();

            while (($line = fgetcsv($fh, escape: '\\')) !== false) {
                if (count($line) < count($header)) {
                    continue;
                }
                $fileTotal++;
                $lat = (float) $line[$col['latitude']];
                $lon = (float) $line[$col['longitude']];
                if ($lat < $b['lat_min'] || $lat > $b['lat_max'] || $lon < $b['lon_min'] || $lon > $b['lon_max']) {
                    continue;
                }
                $instrument = strtoupper(trim($line[$col['instrument']] ?? '')) ?: (isset($col['bright_ti4']) ? 'VIIRS' : 'MODIS');
                $confidence = trim($line[$col['confidence']]);
                $type = isset($col['type']) ? trim($line[$col['type']]) : null;
                if (! FireHistoryService::keep($type, $instrument, $confidence)) {
                    continue;
                }
                $fileKept++;
                $rows[] = [
                    'latitude' => round($lat, 5), 'longitude' => round($lon, 5),
                    'acq_date' => trim($line[$col['acq_date']]),
                    'acq_time' => str_pad(trim($line[$col['acq_time']]), 4, '0', STR_PAD_LEFT),
                    'instrument' => $instrument, 'confidence' => $confidence,
                    'frp' => isset($col['frp']) && is_numeric($line[$col['frp']]) ? (float) $line[$col['frp']] : null,
                    'type' => $type === null || $type === '' ? null : (int) $type,
                    'created_at' => $now, 'updated_at' => $now,
                ];
                if (count($rows) === 500) {
                    DB::table('fire_detections')->insertOrIgnore($rows);
                    $rows = [];
                }
            }
            fclose($fh);
            if ($rows) {
                DB::table('fire_detections')->insertOrIgnore($rows);
            }
            $total += $fileTotal;
            $kept += $fileKept;
            $this->line(sprintf('  %-40s %7d rows, %7d kept', basename($file), $fileTotal, $fileKept));
        }

        $this->newLine();
        $this->info(sprintf('%d detections kept of %d rows (%d files). Stored in total: %d.',
            $kept, $total, count($files), DB::table('fire_detections')->count()));

        return self::SUCCESS;
    }
}
