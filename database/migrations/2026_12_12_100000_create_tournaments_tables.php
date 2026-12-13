<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sport_id')->constrained();
            $table->foreignId('created_by')->constrained('users');
            $table->string('name', 140);
            $table->string('slug', 160)->unique();
            $table->text('description')->nullable();
            $table->text('rules')->nullable();
            $table->string('location', 190)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->dateTime('registration_deadline');
            $table->decimal('registration_fee', 10, 2)->nullable(); // informativo
            $table->string('participant_type', 20);   // individual | pair | team
            $table->unsignedTinyInteger('team_size')->default(1);
            $table->string('format', 30);              // knockout | round_robin | groups_knockout
            $table->json('settings');                  // puntos, desempates, grupos, clasificados, tercer puesto
            $table->string('status', 30)->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'starts_on']);
            $table->index(['club_id', 'status']);
        });

        Schema::create('tournament_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('max_participants');
            $table->string('requirements', 300)->nullable(); // texto visible (nivel, edad…)
            $table->string('fixture_status', 20)->default('none'); // none | draft | published
            $table->dateTime('fixture_published_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['tournament_id', 'name']);
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sport_id')->constrained();
            $table->string('name', 120);
            $table->foreignId('captain_user_id')->constrained('users');
            $table->timestamps();
        });

        Schema::create('team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('player');   // captain | player
            $table->string('status', 20)->default('pending'); // pending | accepted | declined
            $table->dateTime('responded_at')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'user_id']);
        });

        Schema::create('tournament_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tournament_category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained();
            $table->foreignId('registered_by')->constrained('users');
            $table->string('status', 20); // incomplete | confirmed | rejected | cancelled
            $table->unsignedSmallInteger('seed')->nullable();
            $table->string('notes', 300)->nullable();
            $table->timestamps();

            $table->unique(['tournament_category_id', 'team_id']);
            $table->index(['tournament_category_id', 'status']);
        });

        // Un jugador no puede estar dos veces en la misma categoría (garantía en la BD).
        Schema::create('registration_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')->constrained('tournament_registrations')->cascadeOnDelete();
            $table->foreignId('tournament_category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->unique(['tournament_category_id', 'user_id']);
        });

        Schema::create('tournament_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_category_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // round_robin | group | knockout
            $table->unsignedTinyInteger('sequence');
            $table->string('name', 60);
            $table->timestamps();
        });

        Schema::create('tournament_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stage_id')->constrained('tournament_stages')->cascadeOnDelete();
            $table->string('name', 20);
            $table->unsignedTinyInteger('sequence');
        });

        Schema::create('tournament_group_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('tournament_groups')->cascadeOnDelete();
            $table->foreignId('registration_id')->constrained('tournament_registrations')->cascadeOnDelete();

            $table->unique(['group_id', 'registration_id']);
        });

        Schema::create('tournament_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tournament_category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('tournament_stages')->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('tournament_groups')->cascadeOnDelete();
            $table->unsignedTinyInteger('round');
            $table->string('round_name', 40);
            $table->unsignedSmallInteger('position');
            $table->foreignId('home_registration_id')->nullable()->constrained('tournament_registrations');
            $table->foreignId('away_registration_id')->nullable()->constrained('tournament_registrations');
            $table->boolean('is_bye')->default(false);
            $table->foreignId('next_match_id')->nullable()->constrained('tournament_matches')->nullOnDelete();
            $table->string('next_match_slot', 4)->nullable(); // home | away
            $table->foreignId('winner_registration_id')->nullable()->constrained('tournament_registrations');
            $table->foreignId('facility_id')->nullable()->constrained();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('scheduled_at')->nullable();
            $table->string('status', 20)->default('scheduled'); // scheduled | played | walkover | bye
            $table->timestamps();

            $table->index(['stage_id', 'round']);
            $table->index('scheduled_at');
        });

        Schema::create('match_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_id')->constrained('tournament_matches')->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->boolean('is_current')->default(true);
            $table->json('score');
            $table->boolean('walkover')->default(false);
            $table->unsignedSmallInteger('home_sets')->default(0);
            $table->unsignedSmallInteger('away_sets')->default(0);
            $table->unsignedSmallInteger('home_games')->default(0);
            $table->unsignedSmallInteger('away_games')->default(0);
            $table->unsignedSmallInteger('home_points')->default(0); // goles o puntos
            $table->unsignedSmallInteger('away_points')->default(0);
            $table->foreignId('winner_registration_id')->nullable()->constrained('tournament_registrations'); // null = empate
            $table->foreignId('recorded_by')->constrained('users');
            $table->string('reason', 300)->nullable(); // obligatorio en correcciones
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['match_id', 'version']);
        });

        // Tabla derivada: se recalcula completa desde los resultados vigentes.
        Schema::create('standings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stage_id')->constrained('tournament_stages')->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('tournament_groups')->cascadeOnDelete();
            $table->foreignId('registration_id')->constrained('tournament_registrations')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->unsignedSmallInteger('played')->default(0);
            $table->unsignedSmallInteger('won')->default(0);
            $table->unsignedSmallInteger('drawn')->default(0);
            $table->unsignedSmallInteger('lost')->default(0);
            $table->smallInteger('points')->default(0);
            $table->unsignedSmallInteger('sets_for')->default(0);
            $table->unsignedSmallInteger('sets_against')->default(0);
            $table->unsignedSmallInteger('games_for')->default(0);
            $table->unsignedSmallInteger('games_against')->default(0);
            $table->unsignedSmallInteger('score_for')->default(0);     // goles o puntos
            $table->unsignedSmallInteger('score_against')->default(0);
            $table->timestamps();

            $table->unique(['stage_id', 'registration_id']);
        });

        DB::statement('ALTER TABLE tournaments ADD CONSTRAINT tournaments_dates_chk CHECK (ends_on >= starts_on)');
    }

    public function down(): void
    {
        foreach (['standings', 'match_results', 'tournament_matches', 'tournament_group_participants', 'tournament_groups',
            'tournament_stages', 'registration_players', 'tournament_registrations', 'team_members', 'teams',
            'tournament_categories', 'tournaments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
