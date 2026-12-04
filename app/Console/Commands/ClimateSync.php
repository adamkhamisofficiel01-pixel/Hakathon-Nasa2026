<?php

namespace App\Console\Commands;

use App\Models\City;
use App\Services\FarmIndicators;
use App\Services\NasaPowerService;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;

/**
 * Downloads the full NASA POWER record (1981 → today) for every city, or one city: monthly GWETROOT, GWETTOP,
 * T2M/PRECTOTCORR into `climate_data`, and yearly farmer indicators (from daily data) into
 * `climate_indicators`, plus the growing-season indicators used by the rotation planner. Run once after seeding (and before a demo) so pages
 * never depend on NASA being reachable.
 */
class ClimateSync extends Command
{
    protected $signature = 'climate:sync
        {--city= : City id or exact name (default: all cities)}
        {--monthly-only : Skip the daily download used for the farmer indicators}';

    protected $description = 'Fetch and store NASA POWER data: monthly T2M/PRECTOTCORR/GWETROOT/GWETTOP, yearly farmer indicators and growing-season indicators (from daily T2M_MAX/T2M_MIN/PRECTOTCORR)';

    public function handle(NasaPowerService $power, FarmIndicators $indicators): int
    {
        $option = $this->option('city');
        $cities = $option === null
            ? City::orderBy('name')->get()
            : City::where('id', $option)->orWhere('name', $option)->get();

        if ($cities->isEmpty()) {
            $this->error($option === null ? 'No cities in the database. Run: php artisan db:seed' : "City not found: {$option}");

            return self::FAILURE;
        }

        $failed = 0;
        foreach ($cities as $i => $city) {
            if ($i > 0) {
                Sleep::sleep(1); // be gentle with the NASA API (faked in tests)
            }

            try {
                $months = $power->sync($city);
                $years = $this->option('monthly-only') ? null : $power->syncIndicators($city, $indicators);
                $this->line(sprintf('  %-14s %4d months stored', $city->name, $months)
                    . ($years === null ? '' : sprintf(', farmer + season indicators for %d years', $years)));
            } catch (\Throwable $e) {
                $failed++;
                report($e);
                $this->error(sprintf('  %-14s failed: %s', $city->name, $e->getMessage()));
            }
        }

        $this->newLine();
        $failed
            ? $this->warn("{$failed} of {$cities->count()} cities failed. Run the command again for those cities.")
            : $this->info("All {$cities->count()} cities synced.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
