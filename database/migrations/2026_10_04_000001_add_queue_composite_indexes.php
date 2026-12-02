<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add the composite indexes required by the per-request queue processing.
 *
 * Measured on the live database (EXPLAIN): unit_queues (~1.7M rows) was only indexed on planet_id,
 * so every planet update scanned thousands of rows of that planet to find the few unprocessed ones.
 * The jobs table was missing the (queue, reserved_at, available_at) index used by the queue worker polling.
 */
return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasIndex('unit_queues', 'idx_unit_queues_planet_processed')) {
            Schema::table('unit_queues', function (Blueprint $table) {
                $table->index(['planet_id', 'processed', 'time_start'], 'idx_unit_queues_planet_processed');
            });
        }

        if (!Schema::hasIndex('building_queues', 'idx_building_queues_planet_processed')) {
            Schema::table('building_queues', function (Blueprint $table) {
                $table->index(['planet_id', 'processed'], 'idx_building_queues_planet_processed');
            });
        }

        if (!Schema::hasIndex('research_queues', 'idx_research_queues_planet_processed')) {
            Schema::table('research_queues', function (Blueprint $table) {
                $table->index(['planet_id', 'processed'], 'idx_research_queues_planet_processed');
            });
        }

        if (!Schema::hasIndex('jobs', 'jobs_queue_reserved_at_available_at_index')) {
            Schema::table('jobs', function (Blueprint $table) {
                $table->index(['queue', 'reserved_at', 'available_at'], 'jobs_queue_reserved_at_available_at_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('unit_queues', function (Blueprint $table) {
            $table->dropIndex('idx_unit_queues_planet_processed');
        });

        Schema::table('building_queues', function (Blueprint $table) {
            $table->dropIndex('idx_building_queues_planet_processed');
        });

        Schema::table('research_queues', function (Blueprint $table) {
            $table->dropIndex('idx_research_queues_planet_processed');
        });

        Schema::table('jobs', function (Blueprint $table) {
            $table->dropIndex('jobs_queue_reserved_at_available_at_index');
        });
    }
};
