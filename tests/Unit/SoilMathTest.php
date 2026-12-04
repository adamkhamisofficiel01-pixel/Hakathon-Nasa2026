<?php

namespace Tests\Unit;

use App\Services\SoilMath;
use PHPUnit\Framework\TestCase;

class SoilMathTest extends TestCase
{
    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(__DIR__ . "/../Fixtures/$name"), true);
    }

    public function test_parses_a_real_response_with_its_own_d_factors_and_depth_weights(): void
    {
        // Saved real response, farmland 5 km north of Marrakech. Layers 0-5, 5-15, 15-30 cm → weights 5, 10, 15.
        $soil = SoilMath::parse($this->fixture('soilgrids_marrakech_north_5km.json'));

        // clay g/kg (d_factor 10 → %): (216·5 + 213·10 + 236·15) / 30 / 10 = 22.5 %
        $this->assertSame(22.5, $soil['clay']);
        // sand (514·5 + 529·10 + 524·15) / 300 = 52.4 %
        $this->assertSame(52.4, $soil['sand']);
        $this->assertSame(25.1, $soil['silt']);   // (270·5 + 258·10 + 240·15) / 300
        // pH·10 (d_factor 10): (79·5 + 80·10 + 79·15) / 300 = 7.93
        $this->assertSame(7.93, $soil['ph']);
        // SOC dg/kg (d_factor 10 → g/kg): (99·5 + 80·10 + 55·15) / 300 = 7.07
        $this->assertSame(7.07, $soil['soc']);
        // nitrogen cg/kg (d_factor 100 → g/kg): (161·5 + 125·10 + 75·15) / 3000 = 1.06
        $this->assertSame(1.06, $soil['nitrogen']);
        $this->assertTrue(SoilMath::hasData($soil));
    }

    public function test_conversion_follows_the_d_factor_given_in_the_response(): void
    {
        $layer = fn (int $factor) => ['properties' => ['layers' => [[
            'name' => 'nitrogen', 'unit_measure' => ['d_factor' => $factor],
            'depths' => [['range' => ['top_depth' => 0, 'bottom_depth' => 30], 'values' => ['mean' => 300]]],
        ]]]];

        $this->assertSame(3.0, SoilMath::parse($layer(100))['nitrogen']);
        $this->assertSame(30.0, SoilMath::parse($layer(10))['nitrogen']);
    }

    public function test_masked_points_have_no_data(): void
    {
        // Saved real response for the centre of Marrakech: SoilGrids masks urban areas (all null).
        $soil = SoilMath::parse($this->fixture('soilgrids_marrakech_centre_masked.json'));

        $this->assertSame(['clay' => null, 'sand' => null, 'silt' => null, 'soc' => null, 'ph' => null, 'nitrogen' => null], $soil);
        $this->assertFalse(SoilMath::hasData($soil));
    }

    public function test_usda_texture_classes(): void
    {
        // [clay, sand, silt] => class, one point well inside each of the 12 classes of the USDA triangle.
        $cases = [
            [3, 92, 5, 'sand'], [6, 82, 12, 'loamy_sand'], [12, 65, 23, 'sandy_loam'], [20, 40, 40, 'loam'],
            [15, 20, 65, 'silt_loam'], [5, 5, 90, 'silt'], [27, 60, 13, 'sandy_clay_loam'], [33, 33, 34, 'clay_loam'],
            [34, 10, 56, 'silty_clay_loam'], [40, 50, 10, 'sandy_clay'], [45, 5, 50, 'silty_clay'], [60, 20, 20, 'clay'],
        ];
        foreach ($cases as [$clay, $sand, $silt, $expected]) {
            $this->assertSame($expected, SoilMath::textureClass($clay, $sand, $silt), "clay $clay sand $sand silt $silt");
        }

        // The Marrakech farmland sample (22.5 / 52.4 / 25.1) is a sandy clay loam.
        $this->assertSame('sandy_clay_loam', SoilMath::textureClass(22.5, 52.4, 25.1));
        // Fractions that do not add up to 100 are normalised first (same proportions as the loam case).
        $this->assertSame('loam', SoilMath::textureClass(10, 20, 20));
    }

    public function test_texture_groups_and_organic_matter_classes(): void
    {
        $this->assertSame('light', SoilMath::textureGroup('sandy_loam'));
        $this->assertSame('medium', SoilMath::textureGroup('clay_loam'));
        $this->assertSame('heavy', SoilMath::textureGroup('silty_clay'));
        foreach (SoilMath::TEXTURES as $t) {
            $this->assertContains(SoilMath::textureGroup($t), ['light', 'medium', 'heavy']);
        }

        $rule = (require __DIR__ . '/../../config/crops.php')['soil']['organic_matter'];
        $this->assertSame('low', SoilMath::organicMatterClass(5.0, $rule));     // 0.86 % OM
        $this->assertSame('medium', SoilMath::organicMatterClass(7.07, $rule)); // 1.22 % OM
        $this->assertSame('high', SoilMath::organicMatterClass(15.0, $rule));   // 2.59 % OM
    }
}
