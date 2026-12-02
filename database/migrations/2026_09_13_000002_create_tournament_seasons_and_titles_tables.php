<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('tournament_seasons', function (Blueprint $table) {
            $table->id();
            $table->string('name', 128);
            $table->string('theme', 64)->default('standard'); // standard, dark_matter_rush, iron_plasma, celestial_odyssey
            $table->string('status', 32)->default('active'); // active, completed
            $table->timestamp('starts_at')->useCurrent();
            $table->timestamp('ends_at');
            $table->timestamps();

            $table->index(['status', 'ends_at']);
        });

        Schema::create('tournament_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('season_id')->constrained('tournament_seasons')->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->unsignedBigInteger('raid_points')->default(0);
            $table->unsignedBigInteger('destruction_points')->default(0);
            $table->unsignedBigInteger('debris_points')->default(0);
            $table->unsignedBigInteger('expedition_points')->default(0);
            $table->unsignedBigInteger('total_score')->default(0);
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unique(['season_id', 'user_id']);
            $table->index(['season_id', 'total_score']);
            $table->index(['season_id', 'raid_points']);
            $table->index(['season_id', 'destruction_points']);
            $table->index(['season_id', 'debris_points']);
        });

        Schema::create('user_titles', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->string('title_key', 64); // warlord, scourge_of_the_void, grand_harvester, celestial_admiral, apex_raider
            $table->foreignId('season_id')->nullable()->constrained('tournament_seasons')->nullOnDelete();
            $table->boolean('is_active')->default(false);
            $table->timestamp('awarded_at')->useCurrent();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['user_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('user_titles');
        Schema::dropIfExists('tournament_scores');
        Schema::dropIfExists('tournament_seasons');
    }
};
