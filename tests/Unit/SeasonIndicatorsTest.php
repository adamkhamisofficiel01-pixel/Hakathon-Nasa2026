<?php

namespace Tests\Unit;

use App\Services\SeasonIndicators;
use PHPUnit\Framework\TestCase;

class SeasonIndicatorsTest extends TestCase
{
    /**
     * Daily series from $from to $to (inclusive): [tmax, tmin, rain], each ['YYYYMMDD' => value].
     * The callbacks receive the date.
     */
    private function days(string $from, string $to, callable $tmax, callable $tmin, callable $rain): array
    {
        $t = $n = $r = [];
        for ($d = new \DateTimeImmutable($from); $d <= new \DateTimeImmutable($to); $d = $d->modify('+1 day')) {
            $k = $d->format('Ymd');
            $t[$k] = $tmax($d);
            $n[$k] = $tmin($d);
            $r[$k] = $rain($d);
        }

        return [$t, $n, $r];
    }

    public function test_season_rain_runs_from_september_to_may_and_goes_to_the_harvest_year(): void
    {
        // 1 mm every day from 1 Jan 2019 to 31 Dec 2020; 100 mm on 31 Aug 2019 and on 1 Jun 2020 (both outside the season).
        [$t, $n, $r] = $this->days('2019-01-01', '2020-12-31',
            fn () => 20.0, fn () => 8.0,
            fn ($d) => in_array($d->format('Y-m-d'), ['2019-08-31', '2020-06-01']) ? 100.0 : 1.0);

        $out = (new SeasonIndicators)->daily($t, $n, $r);

        // 1 Sep 2019 → 31 May 2020 = 274 days (2020 is a leap year: 30+31+30+31+31+29+31+30+31).
        $this->assertSame([2020 => 274.0], $out['season_rain']);
    }

    public function test_leap_and_common_years_count_february_correctly(): void
    {
        // Frost every day: the Dec–Feb window has 31+31+29 = 91 days in 2020 and 90 in 2021.
        [$t, $n, $r] = $this->days('2019-01-01', '2021-12-31', fn () => 15.0, fn () => -1.0, fn () => 0.0);

        $out = (new SeasonIndicators)->daily($t, $n, $r);

        $this->assertSame(91.0, $out['frost_days'][2020]);
        $this->assertSame(90.0, $out['frost_days'][2021]);
    }

    public function test_spring_heat_days_count_only_march_to_may_at_the_threshold(): void
    {
        // 32 °C (counts: ≥ threshold) in March–May and in June (outside the window); 31.9 °C elsewhere.
        [$t, $n, $r] = $this->days('2021-01-01', '2021-12-31',
            fn ($d) => in_array((int) $d->format('n'), [3, 4, 5, 6]) ? 32.0 : 31.9,
            fn () => 10.0, fn () => 0.0);

        $out = (new SeasonIndicators)->daily($t, $n, $r);

        $this->assertSame([2021 => 92.0], $out['spring_heat_days']); // 31 + 30 + 31
        $this->assertSame([], $out['season_rain']);                  // no Sep–Dec 2020 data: incomplete season
    }

    public function test_frost_threshold_is_inclusive_at_zero(): void
    {
        [$t, $n, $r] = $this->days('2020-01-01', '2021-12-31', fn () => 15.0,
            fn ($d) => match ($d->format('m-d')) { '12-10' => 0.0, '01-15' => 0.1, '02-01' => -3.0, default => 5.0 },
            fn () => 0.0);

        $out = (new SeasonIndicators)->daily($t, $n, $r);

        $this->assertSame(2.0, $out['frost_days'][2021]); // 10 Dec 2020 (0 °C) and 1 Feb 2021; 0.1 °C does not count
    }

    public function test_longest_dry_spell_is_measured_inside_november_to_march(): void
    {
        // Rain (5 mm) every 10th day of the year, except a 40-day gap ending 20 Jan 2021; October is dry too
        // but outside the window, so the spell may not start before 1 Nov.
        [$t, $n, $r] = $this->days('2020-01-01', '2021-12-31', fn () => 18.0, fn () => 6.0, function ($d) {
            $s = $d->format('Y-m-d');
            if ($s >= '2020-10-01' && $s <= '2020-11-04') {
                return 0.0; // dry October + first days of November
            }
            if ($s >= '2020-12-12' && $s <= '2021-01-20') {
                return 0.5; // 40 days, all below 1 mm
            }

            return ((int) $d->format('z')) % 10 === 0 ? 5.0 : 0.0;
        });

        $out = (new SeasonIndicators)->daily($t, $n, $r);

        $this->assertGreaterThanOrEqual(40.0, $out['season_dry_spell'][2021]);
        $this->assertLessThan(60.0, $out['season_dry_spell'][2021]); // the dry October is cut at 1 Nov
    }

    public function test_a_missing_day_skips_only_the_indicators_whose_window_contains_it(): void
    {
        [$t, $n, $r] = $this->days('2020-01-01', '2021-12-31', fn () => 20.0, fn () => 5.0, fn () => 2.0);
        $r['20201015'] = -999.0; // fill value in October: inside the rain window, outside the dry-spell window
        unset($n['20210110']);   // missing minimum temperature in January: inside the frost window

        $out = (new SeasonIndicators)->daily($t, $n, $r);

        $this->assertArrayNotHasKey(2021, $out['season_rain']);
        $this->assertArrayNotHasKey(2021, $out['frost_days']);
        $this->assertSame(0.0, $out['season_dry_spell'][2021]);
        $this->assertSame(0.0, $out['spring_heat_days'][2021]);
    }

    public function test_root_zone_wetness_is_the_november_to_april_mean(): void
    {
        $m = ['202010' => 0.9, '202011' => 0.3, '202012' => 0.4, '202101' => 0.5, '202102' => 0.6, '202103' => 0.5,
            '202104' => 0.3, '202105' => 0.9, '202113' => 0.5, '202111' => 0.2, '202112' => -999, '202201' => 0.4];

        $out = (new SeasonIndicators)->gwetroot($m);

        $this->assertSame([2021 => 0.433], $out); // 2022 is skipped: Dec 2021 is a fill value
    }

    public function test_percentile_uses_linear_interpolation(): void
    {
        $v = [10, 40, 20, 30, 50];
        $this->assertSame(30.0, SeasonIndicators::percentile($v, 50));
        $this->assertEqualsWithDelta(18.0, SeasonIndicators::percentile($v, 20), 1e-9); // numpy: 18.0
        $this->assertEqualsWithDelta(42.0, SeasonIndicators::percentile($v, 80), 1e-9); // numpy: 42.0
    }

    public function test_thresholds_come_from_the_config_file_with_sources(): void
    {
        $config = require __DIR__ . '/../../config/crops.php';
        foreach (['spring_heat', 'frost', 'dry_day'] as $k) {
            $this->assertIsNumeric($config['thresholds'][$k]['value']);
            $this->assertNotEmpty($config['thresholds'][$k]['source']);
        }

        $calc = SeasonIndicators::fromConfig($config['thresholds']);
        [$t, $n, $r] = $this->days('2021-03-01', '2021-05-31', fn () => 32.0, fn () => 10.0, fn () => 0.0);
        $this->assertSame(92.0, $calc->daily($t, $n, $r)['spring_heat_days'][2021]);
    }
}
