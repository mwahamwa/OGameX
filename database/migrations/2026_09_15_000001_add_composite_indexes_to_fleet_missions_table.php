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
        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->index(['planet_id_to', 'processed', 'time_arrival'], 'idx_fm_to_proc_arr');
            $table->index(['planet_id_from', 'processed', 'time_arrival'], 'idx_fm_from_proc_arr');
            $table->index(['user_id', 'processed', 'time_arrival'], 'idx_fm_user_proc_arr');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->dropIndex('idx_fm_to_proc_arr');
            $table->dropIndex('idx_fm_from_proc_arr');
            $table->dropIndex('idx_fm_user_proc_arr');
        });
    }
};
