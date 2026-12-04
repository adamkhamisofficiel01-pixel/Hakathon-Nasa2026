<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Topsoil (0–30 cm, depth-weighted) from ISRIC SoilGrids v2.0 for each location. One row per city.
 * Units after conversion: clay / sand / silt in %, soc and nitrogen in g/kg, ph in pH units (H2O).
 * sample_lat / sample_lon: where SoilGrids was actually queried (city centres are masked as urban,
 * so the nearest farmland point is used and recorded here).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('soil_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->unique()->constrained()->cascadeOnDelete();
            $table->double('clay')->nullable();
            $table->double('sand')->nullable();
            $table->double('silt')->nullable();
            $table->double('soc')->nullable();
            $table->double('ph')->nullable();
            $table->double('nitrogen')->nullable();
            $table->string('texture_class', 32)->nullable();
            $table->decimal('sample_lat', 8, 4)->nullable();
            $table->decimal('sample_lon', 8, 4)->nullable();
            $table->string('source', 64);
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('soil_profiles');
    }
};
