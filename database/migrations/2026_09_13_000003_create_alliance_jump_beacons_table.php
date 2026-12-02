<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::dropIfExists('alliance_jump_beacons');

        Schema::create('alliance_jump_beacons', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('planet_id');
            $table->unsignedBigInteger('alliance_id');
            $table->unsignedTinyInteger('level')->default(1);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('range_systems')->default(50); // Effective radius in solar systems
            $table->unsignedTinyInteger('speed_bonus_percent')->default(30); // 30% reduction in flight time
            $table->timestamps();

            $table->foreign('planet_id')->references('id')->on('planets')->cascadeOnDelete();
            $table->foreign('alliance_id')->references('id')->on('alliances')->cascadeOnDelete();
            $table->unique('planet_id');
            $table->index(['alliance_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('alliance_jump_beacons');
    }
};
