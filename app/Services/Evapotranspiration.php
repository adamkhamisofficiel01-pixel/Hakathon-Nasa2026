<?php

namespace App\Services;

/**
 * Reference evapotranspiration and irrigation need (pure functions, no I/O).
 *
 * Source: Allen, Pereira, Raes & Smith (1998), FAO Irrigation and Drainage Paper 56, "Crop evapotranspiration"
 * (https://www.fao.org/4/x0490e/x0490e00.htm): Penman–Monteith (Eq. 6) with monthly data (Box 11, Example 17),
 * extraterrestrial radiation (Eq. 21–25), Hargreaves fallback (Eq. 52), soil heat flux for months (Eq. 43),
 * single crop coefficient curve (Chapter 6, Fig. 25).
 * Effective rain: USDA Soil Conservation Service method as used in FAO CROPWAT (Smith 1992, FAO Irrigation and
 * Drainage Paper 46).
 */
class Evapotranspiration
{
    private const GSC = 0.0820;    // solar constant, MJ m-2 min-1
    private const ALBEDO = 0.23;   // grass reference crop
    private const SIGMA = 4.903e-9; // Stefan-Boltzmann, MJ K-4 m-2 day-1

    /** Day of the year in the middle of month $m (FAO-56 Annex 2: J = int(30.4 M − 15)). */
    public static function midMonthDoy(int $m): int
    {
        return (int) (30.4 * $m - 15);
    }

    /** Saturation vapour pressure e°(T), kPa (Eq. 11). */
    public static function svp(float $t): float
    {
        return 0.6108 * exp(17.27 * $t / ($t + 237.3));
    }

    /** Extraterrestrial radiation Ra, MJ m-2 day-1 (Eq. 21–25). */
    public static function ra(float $latDeg, int $doy): float
    {
        $phi = deg2rad($latDeg);
        $dr = 1 + 0.033 * cos(2 * M_PI / 365 * $doy);
        $delta = 0.409 * sin(2 * M_PI / 365 * $doy - 1.39);
        $ws = acos(max(-1.0, min(1.0, -tan($phi) * tan($delta))));

        return 24 * 60 / M_PI * self::GSC * $dr
            * ($ws * sin($phi) * sin($delta) + cos($phi) * cos($delta) * sin($ws));
    }

    /**
     * FAO-56 Penman–Monteith ET0 (mm/day) from monthly averages of daily values.
     *
     * @param  float  $ea  actual vapour pressure, kPa
     * @param  float  $rs  incoming solar radiation, MJ m-2 day-1
     * @param  float  $u2  wind speed at 2 m, m/s
     * @param  float  $g  soil heat flux, MJ m-2 day-1 (Eq. 43 for months)
     */
    public static function penmanMonteithEa(float $tmax, float $tmin, float $ea, float $rs, float $u2,
        float $latDeg, float $z, int $doy, float $g = 0.0): float
    {
        $t = ($tmax + $tmin) / 2;
        $p = 101.3 * ((293 - 0.0065 * $z) / 293) ** 5.26;              // Eq. 7
        $gamma = 0.000665 * $p;                                         // Eq. 8
        $delta = 4098 * self::svp($t) / ($t + 237.3) ** 2;              // Eq. 13
        $es = (self::svp($tmax) + self::svp($tmin)) / 2;                // Eq. 12

        $ra = self::ra($latDeg, $doy);
        $rso = (0.75 + 2e-5 * $z) * $ra;                                // Eq. 37
        $rns = (1 - self::ALBEDO) * $rs;                                // Eq. 38
        $ratio = $rso > 0 ? min(1.0, $rs / $rso) : 1.0;
        $rnl = self::SIGMA * ((($tmax + 273.16) ** 4 + ($tmin + 273.16) ** 4) / 2)
            * (0.34 - 0.14 * sqrt(max(0.0, $ea))) * (1.35 * $ratio - 0.35); // Eq. 39
        $rn = $rns - $rnl;                                              // Eq. 40

        $et0 = (0.408 * $delta * ($rn - $g) + $gamma * 900 / ($t + 273) * $u2 * ($es - $ea))
            / ($delta + $gamma * (1 + 0.34 * $u2));                     // Eq. 6

        return max(0.0, $et0);
    }

    /** Penman–Monteith with relative humidity (ea = RHmean/100 × es, Eq. 19) and the monthly G of Eq. 43. */
    public static function penmanMonteith(float $tmax, float $tmin, float $rhMean, float $rs, float $u2,
        float $latDeg, float $z, int $month, ?float $tPrevMonth = null): float
    {
        $ea = $rhMean / 100 * (self::svp($tmax) + self::svp($tmin)) / 2;
        $g = $tPrevMonth === null ? 0.0 : 0.14 * (($tmax + $tmin) / 2 - $tPrevMonth);

        return self::penmanMonteithEa($tmax, $tmin, $ea, $rs, $u2, $latDeg, $z, self::midMonthDoy($month), $g);
    }

    /** Hargreaves ET0 (mm/day), FAO-56 Eq. 52: needs only Tmax, Tmin and Ra from latitude. */
    public static function hargreaves(float $tmax, float $tmin, float $latDeg, int $doy): float
    {
        $t = ($tmax + $tmin) / 2;

        return max(0.0, 0.0023 * ($t + 17.8) * sqrt(max(0.0, $tmax - $tmin)) * 0.408 * self::ra($latDeg, $doy));
    }

    /**
     * Effective rain of one month (mm), USDA-SCS method as in FAO CROPWAT:
     * P × (125 − 0.2 P) / 125 for P ≤ 250 mm, else 125 + 0.1 P.
     */
    public static function effectiveRain(float $p): float
    {
        $p = max(0.0, $p);

        return $p <= 250 ? $p * (125 - 0.2 * $p) / 125 : 125 + 0.1 * $p;
    }

    /**
     * Crop coefficient for month $i (0-based) of an $n-month season: FAO-56 Fig. 25 curve with the stage
     * fractions [initial, development, mid-season, late] of the season length. The sowing month sits at the start
     * of the curve (Kc ini) and the harvest month at its end (Kc end).
     */
    public static function kc(array $kc, int $i, int $n, array $stages): float
    {
        $f = $n <= 1 ? 0.5 : $i / ($n - 1);
        [$ini, $dev, $mid] = [$stages['initial'], $stages['development'], $stages['mid']];
        if ($f <= $ini) {
            return $kc['ini'];
        }
        if ($f <= $ini + $dev) {
            return $kc['ini'] + ($kc['mid'] - $kc['ini']) * ($f - $ini) / $dev;
        }
        if ($f <= $ini + $dev + $mid) {
            return $kc['mid'];
        }
        $late = max(1e-9, 1 - $ini - $dev - $mid);

        return $kc['mid'] + ($kc['end'] - $kc['mid']) * min(1.0, ($f - $ini - $dev - $mid) / $late);
    }

    /**
     * Seasonal irrigation need (mm): Σ max(0, Kc × ET0 − effective rain) over the season's months.
     *
     * @param  array<int, float>  $et0Mm  ET0 of each month, mm/month
     * @param  array<int, float>  $rainMm  rain of each month, mm/month
     * @param  array<int, float>  $kc  crop coefficient of each month
     */
    public static function irrigationNeed(array $et0Mm, array $rainMm, array $kc): float
    {
        $need = 0.0;
        foreach ($kc as $i => $k) {
            $need += max(0.0, $k * $et0Mm[$i] - self::effectiveRain($rainMm[$i]));
        }

        return $need;
    }

    /** Water volume for an area: 1 mm on 1 ha = 10 m³. */
    public static function cubicMetres(float $mm, float $hectares): float
    {
        return $mm * 10 * $hectares;
    }
}
