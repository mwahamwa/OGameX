<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     *
     * Aligns fresh installs with high-economy production values exceeding 32-bit INT max (2,147,483,647).
     */
    public function up(): void
    {
        Schema::table('planets', function (Blueprint $table) {
            $table->bigInteger('metal_production')->default(0)->change();
            $table->bigInteger('crystal_production')->default(0)->change();
            $table->bigInteger('deuterium_production')->default(0)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $exceedsInt = DB::table('planets')
            ->where('metal_production', '>', 2_147_483_647)
            ->orWhere('crystal_production', '>', 2_147_483_647)
            ->orWhere('deuterium_production', '>', 2_147_483_647)
            ->exists();

        if ($exceedsInt) {
            return;
        }

        Schema::table('planets', function (Blueprint $table) {
            $table->integer('metal_production')->default(0)->change();
            $table->integer('crystal_production')->default(0)->change();
            $table->integer('deuterium_production')->default(0)->change();
        });
    }
};
