<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables used by the app (City, ClimateData, SpaceEvent, Alert models).
 * The unique indexes match the upsert() keys in NasaPowerService and SpaceWeatherService.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('region')->nullable();
            $table->decimal('latitude', 8, 4);
            $table->decimal('longitude', 8, 4);
            $table->timestamps();
        });

        Schema::create('climate_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->string('parameter', 32);
            $table->double('value')->nullable();
            $table->string('unit', 16)->nullable();
            $table->date('recorded_at');
            $table->string('source', 64)->nullable();
            $table->timestamps();
            $table->unique(['city_id', 'parameter', 'recorded_at']);
        });

        Schema::create('space_events', function (Blueprint $table) {
            $table->id();
            $table->string('external_id')->unique();
            $table->string('event_type', 8);
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('intensity')->nullable();
            $table->dateTime('event_date');
            $table->string('source', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_event_id')->constrained()->cascadeOnDelete();
            $table->string('level', 16);
            $table->text('message_fr')->nullable();
            $table->text('message_ar')->nullable();
            $table->text('message_darija')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('space_events');
        Schema::dropIfExists('climate_data');
        Schema::dropIfExists('cities');
    }
};
