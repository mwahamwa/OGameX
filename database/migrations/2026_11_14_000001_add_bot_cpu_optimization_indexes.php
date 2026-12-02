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
        if (!Schema::hasIndex('espionage_reports', 'idx_espionage_reports_coords')) {
            Schema::table('espionage_reports', function (Blueprint $table): void {
                $table->index(['planet_galaxy', 'planet_system', 'planet_position', 'planet_type'], 'idx_espionage_reports_coords');
            });
        }

        if (!Schema::hasIndex('fleet_missions', 'idx_fm_coords_to_active')) {
            Schema::table('fleet_missions', function (Blueprint $table): void {
                $table->index(['galaxy_to', 'system_to', 'position_to', 'processed', 'canceled'], 'idx_fm_coords_to_active');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasIndex('espionage_reports', 'idx_espionage_reports_coords')) {
            Schema::table('espionage_reports', function (Blueprint $table): void {
                $table->dropIndex('idx_espionage_reports_coords');
            });
        }

        if (Schema::hasIndex('fleet_missions', 'idx_fm_coords_to_active')) {
            Schema::table('fleet_missions', function (Blueprint $table): void {
                $table->dropIndex('idx_fm_coords_to_active');
            });
        }
    }
};
