<?php

namespace App\Console\Commands;

use App\Models\City;
use App\Models\SoilProfile;
use App\Services\SoilGridsService;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;

/**
 * Downloads topsoil properties from ISRIC SoilGrids v2.0 (CC-BY 4.0) for every city, or one city, and stores
 * them in `soil_profiles`. Mirrors climate:sync. SoilGrids is slow and rate-limited (≈ 5 calls per minute), so
 * the command pauses between calls; run it once before the demo so the planner never waits on SoilGrids.
 */
class SoilSync extends Command
{
    protected $signature = 'soil:sync
        {--city= : City id or exact name (default: all preset cities)}
        {--force : Fetch again even when a profile is already stored}
        {--pause=12 : Seconds between two SoilGrids calls (fair-use rate limit)}';

    protected $description = 'Fetch and store topsoil (0–30 cm) clay, sand, silt, organic carbon, pH and nitrogen from ISRIC SoilGrids';

    public function handle(SoilGridsService $soil): int
    {
        $option = $this->option('city');
        $cities = $option === null
            ? City::where('is_preset', true)->orderBy('name')->get()
            : City::where('id', $option)->orWhere('name', $option)->get();

        if ($cities->isEmpty()) {
            $this->error($option === null ? 'No cities in the database. Run: php artisan db:seed' : "City not found: {$option}");

            return self::FAILURE;
        }

        $pause = max(0, (int) $this->option('pause'));
        $failed = $skipped = $calls = 0;

        foreach ($cities as $city) {
            if (! $this->option('force') && SoilProfile::where('city_id', $city->id)->exists()) {
                $skipped++;
                $this->line(sprintf('  %-14s already stored (use --force to refresh)', $city->name));
                continue;
            }
            if ($calls++ > 0) {
                Sleep::sleep($pause);
            }

            try {
                $p = $soil->sync($city, pause: $pause);
                if ($p === null) {
                    $failed++;
                    $this->warn(sprintf('  %-14s no SoilGrids data at or around this point (the farmer can still enter the soil)', $city->name));
                    continue;
                }
                $moved = round($p->sample_lat, 4) !== round((float) $city->latitude, 4) || round($p->sample_lon, 4) !== round((float) $city->longitude, 4);
                $this->line(sprintf('  %-14s %-16s clay %4.1f %%  sand %4.1f %%  pH %.1f  SOC %4.1f g/kg%s',
                    $city->name, $p->texture_class, $p->clay, $p->sand, $p->ph, $p->soc,
                    $moved ? sprintf('  (sampled at %.2f, %.2f: the centre is masked)', $p->sample_lat, $p->sample_lon) : ''));
            } catch (\Throwable $e) {
                $failed++;
                report($e);
                $this->error(sprintf('  %-14s failed: %s', $city->name, $e->getMessage()));
            }
        }

        $done = $cities->count() - $failed - $skipped;
        $this->newLine();
        $failed
            ? $this->warn("{$failed} of {$cities->count()} cities have no soil profile. Run the command again for those cities.")
            : $this->info("Soil stored for {$done} cities" . ($skipped ? ", {$skipped} already stored." : '.'));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
