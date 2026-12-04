<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Terrain of a location (land check): elevation and slope from NASA SRTM 30 m via Open Topo Data, computed from a
 * 3×3 grid around the sample point (the SoilGrids sample point when there is one, so soil and slope describe the same
 * farmland). One row per snapped location (cities row).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terrain_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('sample_lat', 9, 5);
            $table->decimal('sample_lon', 9, 5);
            $table->double('elevation')->nullable();   // m, centre of the grid
            $table->double('slope_pct')->nullable();   // %, Horn (1981) 3×3 slope
            $table->string('source', 64);
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terrain_profiles');
    }
};
