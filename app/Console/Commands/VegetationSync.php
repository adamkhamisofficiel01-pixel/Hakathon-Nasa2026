<?php

namespace App\Console\Commands;

use App\Models\City;
use App\Services\VegetationService;
use Illuminate\Console\Command;

/**
 * Downloads MODIS MOD13Q1 NDVI (250 m, 16-day) from the ORNL DAAC Land Product Subsets API for the land check's
 * vegetation history. The API serves at most 10 dates per request and is slow (about 1 minute per request on
 * 2026-11-14): 10 seasons ≈ 23 requests ≈ 20 minutes per location. Resumable: dates already stored are skipped, so the
 * command can be stopped and run again. Run it after terrain:sync (same farmland point).
 */
class VegetationSync extends Command
{
    protected $signature = 'vegetation:sync
        {--city= : City id or exact name (default: all preset cities — slow, see the estimate)}
        {--seasons= : Number of complete Sep–Aug growing seasons (default: land_check.vegetation.seasons)}
        {--pause=1 : Seconds between two API requests}';

    protected $description = 'Fetch and store MODIS NDVI (MOD13Q1, ORNL DAAC) for the land check vegetation history';

    public function handle(VegetationService $veg): int
    {
        $option = $this->option('city');
        $cities = $option === null
            ? City::where('is_preset', true)->orderBy('name')->get()
            : City::where('id', $option)->orWhere('name', $option)->get();
        if ($cities->isEmpty()) {
            $this->error($option === null ? 'No cities in the database. Run: php artisan db:seed' : "City not found: {$option}");

            return self::FAILURE;
        }

        $seasons = (int) ($this->option('seasons') ?: config('land_check.vegetation.seasons.value'));
        [$from, $to] = VegetationService::defaultRange($seasons);
        $requests = (int) ceil(count(VegetationService::composites($from, $to)) / VegetationService::DATES_PER_REQUEST);
        $this->line(sprintf('  %d seasons (%s → %s): up to %d requests per location, about 1 minute each.',
            $seasons, $from->toDateString(), $to->toDateString(), $requests));

        $failed = 0;
        foreach ($cities as $city) {
            try {
                $n = $veg->sync($city, $from, $to, max(0, (int) $this->option('pause')),
                    fn ($done, $total) => $this->line(sprintf('  %-14s request %d / %d', $city->name, $done, $total)));
                $this->info(sprintf('  %-14s %d NDVI values stored', $city->name, $n));
            } catch (\Throwable $e) {
                $failed++;
                report($e);
                $this->error(sprintf('  %-14s failed: %s (run again to resume)', $city->name, $e->getMessage()));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
