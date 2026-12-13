<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sports', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('slug', 60)->unique();
            $table->string('icon', 40)->nullable();
            $table->string('scoring_type', 20); // sets | goals | points
            $table->json('scoring_config');
            $table->json('profile_schema')->nullable();
            $table->unsignedTinyInteger('default_team_size')->default(1);
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('user_sport_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sport_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_favorite')->default(true);
            $table->json('attributes')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'sport_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_sport_profiles');
        Schema::dropIfExists('sports');
    }
};
