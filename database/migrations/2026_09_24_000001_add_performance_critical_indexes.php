<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Critical index for instant unread message counting and tab listing
        Schema::table('messages', function (Blueprint $table) {
            $table->index(['user_id', 'viewed'], 'idx_messages_user_viewed');
        });

        // 2. Critical indexes for planet lookups (active player planets & galaxy coordinates)
        Schema::table('planets', function (Blueprint $table) {
            $table->index(['user_id', 'destroyed', 'planet_type'], 'idx_planets_user_active');
            $table->index(['galaxy', 'system', 'planet'], 'idx_planets_galaxy_coords');
        });

        // 3. Critical index for fleet arrivals queue and scheduler lookups
        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->index(['processed', 'canceled', 'time_arrival'], 'idx_fm_arrivals_queue');
        });

        // 4. Critical index for bot scheduler filtering and vacation mode checks
        Schema::table('users', function (Blueprint $table) {
            $table->index(['is_bot', 'vacation_mode'], 'idx_users_bot_vacation');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('idx_messages_user_viewed');
        });

        Schema::table('planets', function (Blueprint $table) {
            $table->dropIndex('idx_planets_user_active');
            $table->dropIndex('idx_planets_galaxy_coords');
        });

        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->dropIndex('idx_fm_arrivals_queue');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('idx_users_bot_vacation');
        });
    }
};
