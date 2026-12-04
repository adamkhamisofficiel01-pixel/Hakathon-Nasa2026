<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Space Weather module was removed (not part of the "Earth System Trend Detective" challenge).
 * Drops its tables. Kept as a separate migration because the create migration already ran on teammates' machines.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('space_events');
    }

    public function down(): void
    {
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
};
