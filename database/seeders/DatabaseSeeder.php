<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Climate data itself comes from NASA: run `php artisan climate:sync` afterwards.
     */
    public function run(): void
    {
        $this->call(CitySeeder::class);
    }
}
