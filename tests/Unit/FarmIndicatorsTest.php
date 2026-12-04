<?php

namespace Tests\Unit;

use App\Services\FarmIndicators;
use PHPUnit\Framework\TestCase;

class FarmIndicatorsTest extends TestCase
{
    /** Builds one full year of daily values: [tmax, rain] for each 'YYYYMMDD'. */
    private function year(int $year, callable $tmax, callable $rain): array
    {
        $t = $r = [];
        $d = new \DateTimeImmutable("$year-01-01");
        $i = 0;
        while ((int) $d->format('Y') === $year) {
            $key = $d->format('Ymd');
            $t[$key] = $tmax($i, $d);
            $r[$key] = $rain($i, $d);
            $d = $d->modify('+1 day');
            $i++;
        }

        return [$t, $r];
    }

    public function test_counts_hot_days_dry_days_and_longest_dry_spell(): void
    {
        // 2001: hot (≥ 35 °C) on the first 10 days; rain ≥ 1 mm every 20th day, except a 40-day dry gap in July.
        [$t, $r] = $this->year(2001,
            fn ($i) => $i < 10 ? 35.0 : 25.0,
            fn ($i, $d) => ($i % 20 === 0 && $d->format('m') !== '07') ? 5.0 : 0.2,
        );

        $out = (new FarmIndicators)->compute($t, $r);

        $this->assertSame([2001 => 10], $out['hot_days']);
        $wet = count(array_filter($r, fn ($v) => $v >= 1));
        $this->assertSame([2001 => 365 - $wet], $out['dry_days']);
        // Wet days fall on day 180 (29 Jun) and day 220 (8 Aug); 200 (19 Jul) is skipped, so the gap is 39 days.
        $this->assertSame([2001 => 39], $out['max_dry_spell']);
    }

    public function test_threshold_edges(): void
    {
        // 34.9 °C is not hot, 35.0 is; 1.0 mm is not dry, 0.99 is.
        [$t, $r] = $this->year(2003, fn ($i) => $i === 0 ? 35.0 : 34.9, fn ($i) => $i === 0 ? 0.99 : 1.0);

        $out = (new FarmIndicators)->compute($t, $r);

        $this->assertSame(1, $out['hot_days'][2003]);
        $this->assertSame(1, $out['dry_days'][2003]);
        $this->assertSame(1, $out['max_dry_spell'][2003]);
    }

    public function test_dry_spell_is_cut_at_new_year(): void
    {
        // All of 2002 and 2003 dry: each year's longest spell is its own length, not 730.
        [$t1, $r1] = $this->year(2002, fn () => 20.0, fn () => 0.0);
        [$t2, $r2] = $this->year(2003, fn () => 20.0, fn () => 0.0);

        $out = (new FarmIndicators)->compute($t1 + $t2, $r1 + $r2);

        $this->assertSame([2002 => 365, 2003 => 365], $out['max_dry_spell']);
    }

    public function test_incomplete_years_and_fill_values_are_skipped(): void
    {
        [$t, $r] = $this->year(2004, fn () => 30.0, fn () => 0.0); // leap year: 366 days
        $this->assertCount(366, $t);

        $t['20040315'] = -999.0; // one missing day → the whole year is dropped
        [$t2, $r2] = $this->year(2005, fn () => 30.0, fn () => 0.0);
        unset($t2['20051231'], $r2['20051231']); // year cut short

        $out = (new FarmIndicators)->compute($t + $t2, $r + $r2);

        $this->assertSame([], $out['hot_days']);
        $this->assertSame([], $out['max_dry_spell']);
    }
}
