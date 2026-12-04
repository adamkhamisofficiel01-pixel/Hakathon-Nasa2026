<?php

namespace App\Console\Commands;

use App\Models\City;
use App\Models\TerrainProfile;
use App\Services\TerrainService;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;

/**
 * Downloads elevation and slope (NASA SRTM 30 m via Open Topo Data) for every preset city, or one location, and stores
 * them in `terrain_profiles` (land check). One API call per location; the public API allows 1 call per second and
 * 1,000 calls per day, so the command pauses between calls. Run it after soil:sync: the slope is measured at the
 * SoilGrids sample point (the farmland whose soil is shown).
 */
class TerrainSync extends Command
{
    protected $signature = 'terrain:sync
        {--city= : City id or exact name (default: all preset cities)}
        {--force : Fetch again even when a profile is already stored}
        {--pause=2 : Seconds between two Open Topo Data calls (public limit: 1 call per second)}';

    protected $description = 'Fetch and store elevation and slope (NASA SRTM 30 m via Open Topo Data) for the land check';

    public function handle(TerrainService $terrain): int
    {
        $option = $this->option('city');
        $cities = $option === null
            ? City::where('is_preset', true)->orderBy('name')->get()
            : City::where('id', $option)->orWhere('name', $option)->get();

        if ($cities->isEmpty()) {
            $this->error($option === null ? 'No cities in the database. Run: php artisan db:seed' : "City not found: {$option}");

            return self::FAILURE;
        }

        $pause = max(1, (int) $this->option('pause'));
        $failed = $skipped = $calls = 0;

        foreach ($cities as $city) {
            if (! $this->option('force') && TerrainProfile::where('city_id', $city->id)->exists()) {
                $skipped++;
                $this->line(sprintf('  %-14s already stored (use --force to refresh)', $city->name));
                continue;
            }
            if ($calls++ > 0) {
                Sleep::sleep($pause);
            }

            try {
                $t = $terrain->sync($city);
                $this->line(sprintf('  %-14s elevation %5s m  slope %s %%', $city->name,
                    $t->elevation === null ? '–' : round($t->elevation), $t->slope_pct === null ? '–' : $t->slope_pct));
            } catch (\Throwable $e) {
                $failed++;
                report($e);
                $this->error(sprintf('  %-14s failed: %s', $city->name, $e->getMessage()));
            }
        }

        $this->newLine();
        $failed
            ? $this->warn("{$failed} of {$cities->count()} locations failed (Open Topo Data limit or outage). Run the command again later.")
            : $this->info('Terrain stored for ' . ($cities->count() - $skipped) . ' locations' . ($skipped ? ", {$skipped} already stored." : '.'));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
