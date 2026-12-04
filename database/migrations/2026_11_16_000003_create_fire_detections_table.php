<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NASA FIRMS active fire detections (thermal anomalies) for Morocco, imported from the FIRMS Archive Download CSV files
 * by `php artisan fires:import`. Plain latitude / longitude index for bounding-box queries (no PostGIS).
 * The unique key makes a re-import of the same file idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fire_detections', function (Blueprint $table) {
            $table->id();
            $table->decimal('latitude', 9, 5);
            $table->decimal('longitude', 9, 5);
            $table->date('acq_date');
            $table->string('acq_time', 4);
            $table->string('instrument', 8);         // VIIRS | MODIS
            $table->string('confidence', 8);         // VIIRS: l / n / h; MODIS: 0–100
            $table->double('frp')->nullable();       // fire radiative power, MW
            $table->unsignedTinyInteger('type')->nullable(); // archive only: 0 vegetation fire, 1 volcano, 2 static land source, 3 offshore
            $table->timestamps();
            $table->index(['latitude', 'longitude']);
            $table->index('acq_date');
            $table->unique(['latitude', 'longitude', 'acq_date', 'acq_time', 'instrument'], 'fire_detections_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fire_detections');
    }
};
