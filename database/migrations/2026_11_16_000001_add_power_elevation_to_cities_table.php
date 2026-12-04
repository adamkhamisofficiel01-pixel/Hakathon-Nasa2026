<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mean elevation (m) of the NASA POWER grid cell, read from the monthly response (geometry z). Used by the land check's
 * FAO-56 Penman–Monteith ET0 (atmospheric pressure). Null until the next climate:sync.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            $table->decimal('power_elevation', 7, 1)->nullable()->after('longitude');
        });
    }

    public function down(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            $table->dropColumn('power_elevation');
        });
    }
};
