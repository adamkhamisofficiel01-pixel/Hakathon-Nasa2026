<?php

namespace Tests\Unit;

use App\Services\LandCheckService;
use App\Services\SeasonIndicators;
use Tests\TestCase;

/** Land check water section: daily reductions, crop season months, FAO-56 irrigation need, heavy rain. */
class LandCheckWaterTest extends TestCase
{
    private function svc(): LandCheckService
    {
        return new LandCheckService(config('land_check'), config('crops'));
    }

    /** Constant monthly inputs for 1991–2000 (rain only in Nov–Apr). */
    private function monthly(bool $withPm): array
    {
        $m = [];
        foreach (range(1990, 2000) as $y) {
            for ($mo = 1; $mo <= 12; $mo++) {
                $ym = sprintf('%d%02d', $y, $mo);
                $m['T2M_MAX_AVG'][$ym] = 18 + 10 * sin(($mo - 4) / 12 * 2 * M_PI);
                $m['T2M_MIN_AVG'][$ym] = 6 + 8 * sin(($mo - 4) / 12 * 2 * M_PI);
                $m['PRECTOTCORR'][$ym] = in_array($mo, [11, 12, 1, 2, 3, 4], true) ? 70.0 : 5.0;
                if ($withPm) {
                    $m['RH2M'][$ym] = 60.0;
                    $m['WS2M'][$ym] = 2.0;
                    $m['ALLSKY_SFC_SW_DWN'][$ym] = 12 + 12 * sin(($mo - 3) / 12 * 2 * M_PI);
                }
            }
        }

        return $m;
    }

    public function test_heavy_rain_days_and_monthly_means_from_daily_data(): void
    {
        $rain = $tmax = [];
        foreach (range(0, 364) as $d) {
            $date = date('Ymd', strtotime("2001-01-01 +$d days"));
            $rain[$date] = in_array($d, [10, 40, 300], true) ? 35.0 : ($d === 50 ? 29.9 : 0.0);
            $tmax[$date] = substr($date, 4, 2) === '01' ? 15.0 : 25.0;
        }
        $rain['20020101'] = 50.0; // 2002 is incomplete: not counted
        $tmax['20020101'] = -999;  // fill value: ignored

        $this->assertSame([2001 => 3.0], SeasonIndicators::heavyRainDays($rain, 30));
        $means = SeasonIndicators::monthlyMeans($tmax);
        $this->assertSame(15.0, $means['200101']);
        $this->assertSame(25.0, $means['200102']);
        $this->assertArrayNotHasKey('200201', $means);
    }

    public function test_season_months_follow_the_crop_calendar(): void
    {
        $s = $this->svc();
        // Durum wheat: sown Nov–Dec, harvested June → Dec (previous year) to June.
        $this->assertSame([[12, -1], [1, 0], [2, 0], [3, 0], [4, 0], [5, 0], [6, 0]], $s->seasonMonths(config('crops.crops.durum_wheat')));
        // Maize: sown Mar–Apr, harvested Aug–Sep → Apr to Sep, same year.
        $this->assertSame([4, 5, 6, 7, 8, 9], array_column($s->seasonMonths(config('crops.crops.maize')), 0));
        // Alfalfa is perennial: 12 months.
        $this->assertCount(12, $s->seasonMonths(config('crops.crops.alfalfa')));
    }

    public function test_irrigation_need_uses_penman_monteith_and_falls_back_to_hargreaves(): void
    {
        $pm = $this->svc()->irrigation(['monthly' => $this->monthly(true), 'elevation' => 400.0], 33.9, 5);
        $this->assertSame('penman_monteith', $pm['method']);
        $this->assertSame(0, $pm['hargreaves_pct']);

        $w = $pm['crops']['durum_wheat'];
        $this->assertSame(10, $w['seasons']);                              // 1991–2000
        $this->assertSame($w['median_mm'], $w['dry_mm']);                  // identical years → no spread
        $this->assertSame(0, $w['median_mm'] % 10);                        // rounded to 10 mm
        $this->assertEqualsWithDelta($w['median_raw'] * 10 * 5, $w['m3_median'], $w['m3_median'] * 0.05); // mm × 10 × ha, 2 digits
        $this->assertGreaterThan($pm['crops']['faba_bean']['median_mm'], $pm['crops']['maize']['median_mm']); // summer crop needs more

        // No radiation / humidity / wind → Hargreaves for every month, and the badge says so.
        $hg = $this->svc()->irrigation(['monthly' => $this->monthly(false), 'elevation' => 400.0], 33.9, 5);
        $this->assertSame('hargreaves', $hg['method']);
        $this->assertSame(100, $hg['hargreaves_pct']);

        // Without the cell elevation, Penman–Monteith is not used either.
        $this->assertSame('hargreaves', $this->svc()->irrigation(['monthly' => $this->monthly(true), 'elevation' => null], 33.9, 5)['method']);

        // No Tmax / Tmin means → not assessed.
        $this->assertNull($this->svc()->irrigation(['monthly' => ['PRECTOTCORR' => ['199101' => 50.0]], 'elevation' => 400.0], 33.9, 5));
    }

    public function test_heavy_rain_exposure_level(): void
    {
        $s = $this->svc();
        $series = array_fill_keys(range(1990, 2009), 0.0);
        $this->assertSame('low', $s->heavyRain($series)['level']);

        foreach (range(2000, 2009) as $y) {
            $series[$y] = 4.0; // last 10 years: 4 days/year
        }
        $h = $s->heavyRain($series);
        $this->assertSame('high', $h['level']);   // worse of median (2) and recent mean (4) > 3
        $this->assertSame(30, $h['mm']);
        $this->assertNull($s->heavyRain([2000 => 1.0]));
    }
    public function test_hargreaves_lowers_confidence_only_above_the_threshold(): void
    {
        $in = ['soil' => ['texture' => 'loam'], 'profile' => [], 'location' => ['is_preset' => true]];
        $codes = fn (int $pct) => array_column($this->svc()->confidence($in, ['not_assessed' => [], 'water' => ['irrigation' => ['hargreaves_pct' => $pct]]])['reasons'], 'code');

        $this->assertNotContains('et0_fallback', $codes(1));   // the last unpublished months only
        $this->assertContains('et0_fallback', $codes(100));
    }
}
