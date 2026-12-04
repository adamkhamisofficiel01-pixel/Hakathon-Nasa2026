<?php

namespace App\Services;

/**
 * Soil calculations (pure PHP, no I/O):
 * - parse a SoilGrids v2.0 "properties/query" response into 0–30 cm depth-weighted means,
 *   converting units with each layer's own unit_measure.d_factor (never hard-coded);
 * - USDA soil texture class from clay / sand / silt (the 12 classes of the USDA texture triangle);
 * - FAO Ecocrop texture group (light / medium / heavy) used by the crop catalog;
 * - organic-matter class from soil organic carbon.
 */
class SoilMath
{
    public const PROPERTIES = ['clay', 'sand', 'silt', 'soc', 'phh2o', 'nitrogen'];
    public const DEPTHS = ['0-5cm', '5-15cm', '15-30cm'];

    public const TEXTURES = [
        'sand', 'loamy_sand', 'sandy_loam', 'loam', 'silt_loam', 'silt',
        'sandy_clay_loam', 'clay_loam', 'silty_clay_loam', 'sandy_clay', 'silty_clay', 'clay',
    ];

    /**
     * @return array{clay: ?float, sand: ?float, silt: ?float, soc: ?float, ph: ?float, nitrogen: ?float}
     *         clay/sand/silt in %, soc and nitrogen in g/kg, ph in pH units; null when SoilGrids has no value
     *         (water, urban areas, bare rock…).
     */
    public static function parse(array $response): array
    {
        $out = ['clay' => null, 'sand' => null, 'silt' => null, 'soc' => null, 'ph' => null, 'nitrogen' => null];

        foreach ($response['properties']['layers'] ?? [] as $layer) {
            $name = $layer['name'] ?? null;
            $factor = (float) ($layer['unit_measure']['d_factor'] ?? 0);
            if (! in_array($name, self::PROPERTIES, true) || $factor <= 0) {
                continue;
            }

            $sum = $weight = 0.0;
            foreach ($layer['depths'] ?? [] as $depth) {
                $top = $depth['range']['top_depth'] ?? null;
                $bottom = $depth['range']['bottom_depth'] ?? null;
                $mean = $depth['values']['mean'] ?? null;
                if ($mean === null || $top === null || $bottom === null || $bottom <= $top || $top >= 30) {
                    continue;
                }
                $thickness = min($bottom, 30) - $top;          // only the 0–30 cm part counts
                $sum += ($mean / $factor) * $thickness;          // mapped units → target units
                $weight += $thickness;
            }

            $key = $name === 'phh2o' ? 'ph' : $name;
            $out[$key] = $weight > 0 ? round($sum / $weight, 2) : null;
        }

        return $out;
    }

    /** True when SoilGrids returned usable texture values (false for masked areas such as city centres). */
    public static function hasData(array $parsed): bool
    {
        return $parsed['clay'] !== null && $parsed['sand'] !== null && $parsed['silt'] !== null;
    }

    /**
     * USDA texture class (Soil Survey Manual texture triangle). Fractions are normalised to sum to 100 first,
     * because SoilGrids predicts each fraction separately.
     */
    public static function textureClass(float $clay, float $sand, float $silt): string
    {
        $total = $clay + $sand + $silt;
        if ($total <= 0) {
            throw new \InvalidArgumentException('Empty texture');
        }
        [$clay, $sand, $silt] = [$clay * 100 / $total, $sand * 100 / $total, $silt * 100 / $total];

        return match (true) {
            $silt + 1.5 * $clay < 15 => 'sand',
            $silt + 2 * $clay < 30 => 'loamy_sand',
            ($clay >= 7 && $clay < 20 && $sand > 52) || ($clay < 7 && $silt < 50) => 'sandy_loam',
            $clay >= 7 && $clay < 27 && $silt >= 28 && $silt < 50 && $sand <= 52 => 'loam',
            $silt >= 80 && $clay < 12 => 'silt',
            ($silt >= 50 && $clay >= 12 && $clay < 27) || ($silt >= 50 && $silt < 80 && $clay < 12) => 'silt_loam',
            $clay >= 20 && $clay < 35 && $silt < 28 && $sand > 45 => 'sandy_clay_loam',
            $clay >= 27 && $clay < 40 && $sand > 20 && $sand <= 45 => 'clay_loam',
            $clay >= 27 && $clay < 40 && $sand <= 20 => 'silty_clay_loam',
            $clay >= 35 && $sand > 45 => 'sandy_clay',
            $clay >= 40 && $silt >= 40 => 'silty_clay',
            default => 'clay',
        };
    }

    /** FAO Ecocrop texture group of a USDA class: light (sandy), medium (loamy), heavy (clayey). */
    public static function textureGroup(string $class): string
    {
        return match ($class) {
            'sand', 'loamy_sand', 'sandy_loam' => 'light',
            'sandy_clay', 'silty_clay', 'clay' => 'heavy',
            default => 'medium',
        };
    }

    /**
     * Organic-matter class from soil organic carbon (g/kg): OM % = SOC × factor / 10.
     *
     * @param  array{factor: float, low_below: float, high_above: float}  $rule  from config('crops.soil.organic_matter')
     */
    public static function organicMatterClass(float $socGkg, array $rule): string
    {
        $om = $socGkg * $rule['factor'] / 10;

        return match (true) {
            $om < $rule['low_below'] => 'low',
            $om > $rule['high_above'] => 'high',
            default => 'medium',
        };
    }
}
