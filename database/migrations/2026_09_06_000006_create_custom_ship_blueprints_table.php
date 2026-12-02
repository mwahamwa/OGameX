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
        Schema::create('custom_ship_blueprints', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id')->index();
            $table->string('name', 100);
            $table->string('base_chassis', 50);
            $table->string('hull_module', 50);
            $table->string('weapon_module', 50);
            $table->string('engine_module', 50);
            $table->string('special_module', 50);
            $table->json('rapidfire_settings')->nullable();
            $table->bigInteger('cost_metal')->default(0);
            $table->bigInteger('cost_crystal')->default(0);
            $table->bigInteger('cost_deuterium')->default(0);
            $table->bigInteger('cost_energy')->default(0);
            $table->bigInteger('structural_integrity')->default(0);
            $table->bigInteger('shield')->default(0);
            $table->bigInteger('attack')->default(0);
            $table->bigInteger('speed')->default(0);
            $table->bigInteger('capacity')->default(0);
            $table->bigInteger('fuel_consumption')->default(0);
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custom_ship_blueprints');
    }
};
