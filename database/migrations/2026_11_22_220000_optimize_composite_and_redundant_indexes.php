<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Redundant single-column or strict left-prefix duplicate indexes.
     *
     * @var array<int, array{table: string, name: string, columns: array<int, string>}>
     */
    private array $redundantIndexes = [
        ['table' => 'alliances', 'name' => 'alliances_alliance_tag_index', 'columns' => ['alliance_tag']],
        ['table' => 'alliance_members', 'name' => 'alliance_members_user_id_index', 'columns' => ['user_id']],
        ['table' => 'fleet_missions', 'name' => 'idx_fm_arrivals_queue', 'columns' => ['processed', 'canceled', 'time_arrival']],
        ['table' => 'ignored_players', 'name' => 'ignored_players_user_id_index', 'columns' => ['user_id']],
        ['table' => 'import_exports', 'name' => 'import_exports_user_id_index', 'columns' => ['user_id']],
        ['table' => 'orion_planet_converters', 'name' => 'orion_planet_converters_user_id_index', 'columns' => ['user_id']],
        ['table' => 'planet_custom_ships', 'name' => 'planet_custom_ships_planet_id_index', 'columns' => ['planet_id']],
        ['table' => 'planets', 'name' => 'idx_planets_galaxy_coords', 'columns' => ['galaxy', 'system', 'planet']],
        ['table' => 'users', 'name' => 'users_is_bot_index', 'columns' => ['is_bot']],
    ];

    /**
     * Missing composite indexes for hot query paths.
     *
     * @var array<int, array{table: string, name: string, columns: array<int, string>}>
     */
    private array $compositeIndexes = [
        ['table' => 'battle_reports', 'name' => 'idx_battle_reports_user_created', 'columns' => ['planet_user_id', 'created_at']],
        ['table' => 'auctions', 'name' => 'idx_auctions_finished_endtime', 'columns' => ['is_finished', 'end_time']],
        ['table' => 'custom_ship_queues', 'name' => 'idx_custom_ship_queues_planet_processed', 'columns' => ['planet_id', 'processed']],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->compositeIndexes as $index) {
            $tableName = $index['table'];
            if (Schema::hasTable($tableName) && !Schema::hasIndex($tableName, $index['name'])) {
                Schema::table($tableName, function (Blueprint $table) use ($index): void {
                    $table->index($index['columns'], $index['name']);
                });
            }
        }

        foreach ($this->redundantIndexes as $index) {
            $tableName = $index['table'];
            if (Schema::hasTable($tableName) && Schema::hasIndex($tableName, $index['name'])) {
                Schema::table($tableName, function (Blueprint $table) use ($index): void {
                    $table->dropIndex($index['name']);
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_reverse($this->redundantIndexes) as $index) {
            $tableName = $index['table'];
            if (Schema::hasTable($tableName) && !Schema::hasIndex($tableName, $index['name'])) {
                Schema::table($tableName, function (Blueprint $table) use ($index): void {
                    $table->index($index['columns'], $index['name']);
                });
            }
        }

        foreach (array_reverse($this->compositeIndexes) as $index) {
            $tableName = $index['table'];
            if (Schema::hasTable($tableName) && Schema::hasIndex($tableName, $index['name'])) {
                Schema::table($tableName, function (Blueprint $table) use ($index): void {
                    $table->dropIndex($index['name']);
                });
            }
        }
    }
};
