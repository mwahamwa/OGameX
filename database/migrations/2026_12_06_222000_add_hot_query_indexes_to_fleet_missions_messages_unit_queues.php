<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Hot-path composite and covering indexes identified from MariaDB processlist & disk I/O profiling.
     *
     * @var array<int, array{table: string, name: string, columns: array<int, string>}>
     */
    private array $indexes = [
        [
            'table' => 'fleet_missions',
            'name' => 'idx_fm_to_type_hold_canc',
            'columns' => ['planet_id_to', 'mission_type', 'processed_hold', 'canceled'],
        ],
        [
            'table' => 'fleet_missions',
            'name' => 'idx_fm_type_hold_canc_arr',
            'columns' => ['mission_type', 'processed_hold', 'canceled', 'time_arrival'],
        ],
        [
            'table' => 'fleet_missions',
            'name' => 'idx_fm_user_type_proc_canc_arr_coords',
            'columns' => ['user_id', 'mission_type', 'processed', 'canceled', 'time_arrival', 'galaxy_to', 'system_to', 'position_to'],
        ],
        [
            'table' => 'messages',
            'name' => 'idx_messages_user_created_espionage',
            'columns' => ['user_id', 'created_at', 'espionage_report_id'],
        ],
        [
            'table' => 'unit_queues',
            'name' => 'idx_unit_queues_processed_time_end',
            'columns' => ['processed', 'time_end'],
        ],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->indexes as $index) {
            $tableName = $index['table'];
            if (Schema::hasTable($tableName) && !Schema::hasIndex($tableName, $index['name'])) {
                Schema::table($tableName, function (Blueprint $table) use ($index): void {
                    $table->index($index['columns'], $index['name']);
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_reverse($this->indexes) as $index) {
            $tableName = $index['table'];
            if (Schema::hasTable($tableName) && Schema::hasIndex($tableName, $index['name'])) {
                Schema::table($tableName, function (Blueprint $table) use ($index): void {
                    $table->dropIndex($index['name']);
                });
            }
        }
    }
};
