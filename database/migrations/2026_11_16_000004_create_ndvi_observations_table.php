<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MODIS MOD13Q1 NDVI (250 m, 16-day composites) at the farmland point of a location, from the ORNL DAAC MODIS/VIIRS
 * Land Product Subsets API, filled by `php artisan vegetation:sync` (never during a web request). Land check only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ndvi_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->date('observed_on');              // first day of the 16-day composite
            $table->double('ndvi');                   // −0.2 … 1 (scale 0.0001 applied; fill values not stored)
            $table->decimal('sample_lat', 9, 5);
            $table->decimal('sample_lon', 9, 5);
            $table->timestamps();
            $table->unique(['city_id', 'observed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ndvi_observations');
    }
};
