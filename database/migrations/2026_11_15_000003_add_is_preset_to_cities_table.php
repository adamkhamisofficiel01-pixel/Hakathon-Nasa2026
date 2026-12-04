<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Farmers can drop a pin on their own field: the point is snapped to the NASA POWER grid cell and stored as a
 * `cities` row with is_preset = false, so the whole storage and analysis pipeline works unchanged.
 * Existing rows (the 22 preset cities) keep is_preset = true.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            $table->boolean('is_preset')->default(true)->after('longitude');
            $table->index(['is_preset', 'latitude', 'longitude']);
        });
    }

    public function down(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            $table->dropIndex(['is_preset', 'latitude', 'longitude']);
            $table->dropColumn('is_preset');
        });
    }
};
