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
        Schema::table('planets', function (Blueprint $table) {
            if (!Schema::hasColumn('planets', 'ship_architect')) {
                $table->integer('ship_architect')->default(0)->after('space_dock');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('planets', function (Blueprint $table) {
            if (Schema::hasColumn('planets', 'ship_architect')) {
                $table->dropColumn('ship_architect');
            }
        });
    }
};
