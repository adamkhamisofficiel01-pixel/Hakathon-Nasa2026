<?php

namespace Database\Seeders;

use App\Models\City;
use Illuminate\Database\Seeder;

/**
 * 22 Moroccan locations covering the main agricultural and climatic zones
 * (Atlantic coast, Saïss and Gharb plains, Tadla, Souss, Oriental, pre-Saharan oases).
 * City-centre coordinates; regions follow the 2015 administrative division.
 */
class CitySeeder extends Seeder
{
    public function run(): void
    {
        $cities = [
            ['Agadir', 'أكادير', 'Souss-Massa', 30.4278, -9.5981],
            ['Béni Mellal', 'بني ملال', 'Béni Mellal-Khénifra', 32.3373, -6.3498],
            ['Casablanca', 'الدار البيضاء', 'Casablanca-Settat', 33.5731, -7.5898],
            ['El Jadida', 'الجديدة', 'Casablanca-Settat', 33.2316, -8.5007],
            ['Errachidia', 'الرشيدية', 'Drâa-Tafilalet', 31.9314, -4.4244],
            ['Fès', 'فاس', 'Fès-Meknès', 34.0181, -5.0078],
            ['Guelmim', 'كلميم', 'Guelmim-Oued Noun', 28.9870, -10.0574],
            ['Kénitra', 'القنيطرة', 'Rabat-Salé-Kénitra', 34.2610, -6.5802],
            ['Khouribga', 'خريبكة', 'Béni Mellal-Khénifra', 32.8811, -6.9063],
            ['Laâyoune', 'العيون', 'Laâyoune-Sakia El Hamra', 27.1253, -13.1625],
            ['Larache', 'العرائش', 'Tanger-Tétouan-Al Hoceïma', 35.1932, -6.1557],
            ['Marrakech', 'مراكش', 'Marrakech-Safi', 31.6295, -7.9811],
            ['Meknès', 'مكناس', 'Fès-Meknès', 33.8935, -5.5473],
            ['Nador', 'الناظور', 'Oriental', 35.1681, -2.9335],
            ['Ouarzazate', 'ورزازات', 'Drâa-Tafilalet', 30.9189, -6.8934],
            ['Oujda', 'وجدة', 'Oriental', 34.6814, -1.9086],
            ['Rabat', 'الرباط', 'Rabat-Salé-Kénitra', 34.0209, -6.8416],
            ['Safi', 'آسفي', 'Marrakech-Safi', 32.2994, -9.2372],
            ['Tanger', 'طنجة', 'Tanger-Tétouan-Al Hoceïma', 35.7595, -5.8340],
            ['Taroudant', 'تارودانت', 'Souss-Massa', 30.4703, -8.8770],
            ['Tétouan', 'تطوان', 'Tanger-Tétouan-Al Hoceïma', 35.5785, -5.3684],
            ['Zagora', 'زاكورة', 'Drâa-Tafilalet', 30.3324, -5.8384],
        ];

        foreach ($cities as [$name, $nameAr, $region, $lat, $lon]) {
            City::updateOrCreate(['name' => $name], [
                'name_ar' => $nameAr, 'region' => $region, 'latitude' => $lat, 'longitude' => $lon,
            ]);
        }
    }
}
