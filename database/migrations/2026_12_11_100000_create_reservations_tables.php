<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('facility_id')->nullable()->constrained()->cascadeOnDelete(); // null = todo el club
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('reason', 190);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['club_id', 'starts_at']);
            $table->index(['facility_id', 'starts_at']);
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->unsignedBigInteger('club_id');
            $table->unsignedBigInteger('facility_id');
            $table->foreignId('sport_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name', 120)->nullable();
            $table->string('customer_phone', 30)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->decimal('price', 10, 2);
            $table->char('currency', 3)->default('ARS');
            $table->string('status', 20);          // pending | confirmed | cancelled | completed | no_show
            $table->string('source', 20);          // web | admin | api | tournament
            $table->dateTime('hold_expires_at')->nullable(); // bloqueo temporal mientras el usuario confirma
            $table->dateTime('submitted_at')->nullable();    // el usuario confirmó (si el club aprueba a mano, queda pending)
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancellation_reason', 190)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('club_id')->references('id')->on('clubs')->cascadeOnDelete();
            // FK compuesta: la cancha tiene que pertenecer al mismo club que la reserva.
            $table->foreign(['facility_id', 'club_id'])->references(['id', 'club_id'])->on('facilities');

            $table->index(['club_id', 'starts_at']);
            $table->index(['facility_id', 'starts_at']);
            $table->index(['user_id', 'starts_at']);
            $table->index(['status', 'hold_expires_at']);
        });

        // Garantía final contra reservas superpuestas: cada reserva ocupa "slots" del
        // intervalo de la cancha y la clave primaria impide que dos reservas activas
        // ocupen el mismo slot. Al cancelar o vencer, se borran sus slots.
        Schema::create('reservation_slots', function (Blueprint $table) {
            $table->unsignedBigInteger('facility_id');
            $table->dateTime('slot_start');
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();

            $table->primary(['facility_id', 'slot_start']);
            $table->foreign('facility_id')->references('id')->on('facilities')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_range_chk CHECK (ends_at > starts_at)');
        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_price_chk CHECK (price >= 0)');
        DB::statement('ALTER TABLE facility_blocks ADD CONSTRAINT facility_blocks_range_chk CHECK (ends_at > starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_slots');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('facility_blocks');
    }
};
