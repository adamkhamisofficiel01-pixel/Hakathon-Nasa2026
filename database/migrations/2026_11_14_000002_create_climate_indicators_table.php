<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Yearly farmer-relevant indicators computed from NASA POWER daily data (one row per city, year and indicator):
 * hot_days (T2M_MAX ≥ 35 °C), dry_days (precipitation < 1 mm), max_dry_spell (longest run of dry days).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('climate_indicators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('indicator', 32);
            $table->double('value');
            $table->timestamps();
            $table->unique(['city_id', 'year', 'indicator']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('climate_indicators');
    }
};
