<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('slug', 120);
            $table->string('type', 30);           // indoor | outdoor | covered
            $table->string('surface', 60)->nullable();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->text('description')->nullable();
            $table->json('features')->nullable();
            $table->decimal('base_price', 10, 2);
            $table->char('currency', 3)->default('ARS');
            $table->unsignedSmallInteger('slot_duration_minutes')->default(60);
            $table->unsignedSmallInteger('slot_granularity_minutes')->default(30);
            $table->string('status', 20)->default('active');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['club_id', 'slug']);
            // Permite FKs compuestas (facility_id, club_id) desde reservas y bloqueos.
            $table->unique(['id', 'club_id']);
            $table->index(['club_id', 'status']);
        });

        Schema::create('facility_sports', function (Blueprint $table) {
            $table->foreignId('facility_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sport_id')->constrained()->restrictOnDelete();
            $table->primary(['facility_id', 'sport_id']);
        });

        Schema::create('facility_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('facility_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0 = domingo … 6 = sábado
            // Minutos desde las 00:00 (0..1440). Permite cerrar a las 24:00 y simplifica el cálculo de turnos.
            $table->unsignedSmallInteger('opens_minute');
            $table->unsignedSmallInteger('closes_minute');
            $table->decimal('price', 10, 2)->nullable(); // null = usa base_price
            $table->timestamps();

            $table->index(['facility_id', 'day_of_week']);
        });

        DB::statement('ALTER TABLE facilities ADD CONSTRAINT facilities_price_chk CHECK (base_price >= 0)');
        DB::statement('ALTER TABLE facilities ADD CONSTRAINT facilities_slot_chk CHECK (slot_duration_minutes >= slot_granularity_minutes AND slot_granularity_minutes > 0)');
        DB::statement('ALTER TABLE facility_schedules ADD CONSTRAINT facility_schedules_range_chk CHECK (closes_minute > opens_minute AND closes_minute <= 1440)');
        DB::statement('ALTER TABLE facility_schedules ADD CONSTRAINT facility_schedules_day_chk CHECK (day_of_week BETWEEN 0 AND 6)');
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_schedules');
        Schema::dropIfExists('facility_images');
        Schema::dropIfExists('facility_sports');
        Schema::dropIfExists('facilities');
    }
};
