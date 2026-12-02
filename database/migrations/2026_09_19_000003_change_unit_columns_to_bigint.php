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
            // Ships
            $table->bigInteger('light_fighter')->default(0)->change();
            $table->bigInteger('heavy_fighter')->default(0)->change();
            $table->bigInteger('cruiser')->default(0)->change();
            $table->bigInteger('battle_ship')->default(0)->change();
            $table->bigInteger('battlecruiser')->default(0)->change();
            $table->bigInteger('bomber')->default(0)->change();
            $table->bigInteger('destroyer')->default(0)->change();
            $table->bigInteger('deathstar')->default(0)->change();
            $table->bigInteger('small_cargo')->default(0)->change();
            $table->bigInteger('large_cargo')->default(0)->change();
            $table->bigInteger('colony_ship')->default(0)->change();
            $table->bigInteger('recycler')->default(0)->change();
            $table->bigInteger('espionage_probe')->default(0)->change();
            $table->bigInteger('solar_satellite')->default(0)->change();
            $table->bigInteger('crawler')->default(0)->change();
            $table->bigInteger('reaper')->default(0)->change();
            $table->bigInteger('pathfinder')->default(0)->change();

            // Defense
            $table->bigInteger('rocket_launcher')->default(0)->change();
            $table->bigInteger('light_laser')->default(0)->change();
            $table->bigInteger('heavy_laser')->default(0)->change();
            $table->bigInteger('gauss_cannon')->default(0)->change();
            $table->bigInteger('ion_cannon')->default(0)->change();
            $table->bigInteger('plasma_turret')->default(0)->change();
            $table->bigInteger('small_shield_dome')->default(0)->change();
            $table->bigInteger('large_shield_dome')->default(0)->change();
            $table->bigInteger('anti_ballistic_missile')->default(0)->change();
            $table->bigInteger('interplanetary_missile')->default(0)->change();
        });

        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->bigInteger('light_fighter')->default(0)->change();
            $table->bigInteger('heavy_fighter')->default(0)->change();
            $table->bigInteger('cruiser')->default(0)->change();
            $table->bigInteger('battle_ship')->default(0)->change();
            $table->bigInteger('battlecruiser')->default(0)->change();
            $table->bigInteger('bomber')->default(0)->change();
            $table->bigInteger('destroyer')->default(0)->change();
            $table->bigInteger('deathstar')->default(0)->change();
            $table->bigInteger('small_cargo')->default(0)->change();
            $table->bigInteger('large_cargo')->default(0)->change();
            $table->bigInteger('colony_ship')->default(0)->change();
            $table->bigInteger('recycler')->default(0)->change();
            $table->bigInteger('espionage_probe')->default(0)->change();
            $table->bigInteger('crawler')->default(0)->change();
            $table->bigInteger('reaper')->default(0)->change();
            $table->bigInteger('pathfinder')->default(0)->change();
        });

        Schema::table('unit_queues', function (Blueprint $table) {
            $table->bigInteger('object_amount')->default(0)->change();
            $table->bigInteger('object_amount_progress')->default(0)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('planets', function (Blueprint $table) {
            // Ships
            $table->integer('light_fighter')->default(0)->change();
            $table->integer('heavy_fighter')->default(0)->change();
            $table->integer('cruiser')->default(0)->change();
            $table->integer('battle_ship')->default(0)->change();
            $table->integer('battlecruiser')->default(0)->change();
            $table->integer('bomber')->default(0)->change();
            $table->integer('destroyer')->default(0)->change();
            $table->integer('deathstar')->default(0)->change();
            $table->integer('small_cargo')->default(0)->change();
            $table->integer('large_cargo')->default(0)->change();
            $table->integer('colony_ship')->default(0)->change();
            $table->integer('recycler')->default(0)->change();
            $table->integer('espionage_probe')->default(0)->change();
            $table->integer('solar_satellite')->default(0)->change();
            $table->integer('crawler')->default(0)->change();
            $table->integer('reaper')->default(0)->change();
            $table->integer('pathfinder')->default(0)->change();

            // Defense
            $table->integer('rocket_launcher')->default(0)->change();
            $table->integer('light_laser')->default(0)->change();
            $table->integer('heavy_laser')->default(0)->change();
            $table->integer('gauss_cannon')->default(0)->change();
            $table->integer('ion_cannon')->default(0)->change();
            $table->integer('plasma_turret')->default(0)->change();
            $table->integer('small_shield_dome')->default(0)->change();
            $table->integer('large_shield_dome')->default(0)->change();
            $table->integer('anti_ballistic_missile')->default(0)->change();
            $table->integer('interplanetary_missile')->default(0)->change();
        });

        Schema::table('fleet_missions', function (Blueprint $table) {
            $table->integer('light_fighter')->default(0)->change();
            $table->integer('heavy_fighter')->default(0)->change();
            $table->integer('cruiser')->default(0)->change();
            $table->integer('battle_ship')->default(0)->change();
            $table->integer('battlecruiser')->default(0)->change();
            $table->integer('bomber')->default(0)->change();
            $table->integer('destroyer')->default(0)->change();
            $table->integer('deathstar')->default(0)->change();
            $table->integer('small_cargo')->default(0)->change();
            $table->integer('large_cargo')->default(0)->change();
            $table->integer('colony_ship')->default(0)->change();
            $table->integer('recycler')->default(0)->change();
            $table->integer('espionage_probe')->default(0)->change();
            $table->integer('crawler')->default(0)->change();
            $table->integer('reaper')->default(0)->change();
            $table->integer('pathfinder')->default(0)->change();
        });

        Schema::table('unit_queues', function (Blueprint $table) {
            $table->integer('object_amount')->default(0)->change();
            $table->integer('object_amount_progress')->default(0)->change();
        });
    }
};
