<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('building_queues')) {
            Schema::table('building_queues', function (Blueprint $table): void {
                $table->index(['processed', 'updated_at'], 'idx_building_queues_processed_updated_at');
                $table->index(['canceled', 'updated_at'], 'idx_building_queues_canceled_updated_at');
            });
        }

        if (Schema::hasTable('research_queues')) {
            Schema::table('research_queues', function (Blueprint $table): void {
                $table->index(['processed', 'updated_at'], 'idx_research_queues_processed_updated_at');
                $table->index(['canceled', 'updated_at'], 'idx_research_queues_canceled_updated_at');
            });
        }

        if (Schema::hasTable('lifeform_discovery_logs')) {
            Schema::table('lifeform_discovery_logs', function (Blueprint $table): void {
                $table->index('created_at', 'idx_lifeform_discovery_logs_created_at');
            });
        }

        if (Schema::hasTable('orion_anomalies')) {
            Schema::table('orion_anomalies', function (Blueprint $table): void {
                $table->index(['status', 'expires_at'], 'idx_orion_anomalies_status_expires_at');
                $table->index(['status', 'updated_at'], 'idx_orion_anomalies_status_updated_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orion_anomalies')) {
            Schema::table('orion_anomalies', function (Blueprint $table): void {
                $table->dropIndex('idx_orion_anomalies_status_updated_at');
                $table->dropIndex('idx_orion_anomalies_status_expires_at');
            });
        }

        if (Schema::hasTable('lifeform_discovery_logs')) {
            Schema::table('lifeform_discovery_logs', function (Blueprint $table): void {
                $table->dropIndex('idx_lifeform_discovery_logs_created_at');
            });
        }

        if (Schema::hasTable('research_queues')) {
            Schema::table('research_queues', function (Blueprint $table): void {
                $table->dropIndex('idx_research_queues_canceled_updated_at');
                $table->dropIndex('idx_research_queues_processed_updated_at');
            });
        }

        if (Schema::hasTable('building_queues')) {
            Schema::table('building_queues', function (Blueprint $table): void {
                $table->dropIndex('idx_building_queues_canceled_updated_at');
                $table->dropIndex('idx_building_queues_processed_updated_at');
            });
        }
    }
};
