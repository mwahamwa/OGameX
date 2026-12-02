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
        if (!Schema::hasTable('orion_profiles')) {
            Schema::create('orion_profiles', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('user_id')->unique();
                $table->double('lithium')->default(0);
                $table->double('total_lithium_earned')->default(0);
                $table->double('total_lithium_spent')->default(0);
                $table->timestamp('last_scan_at')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('orion_planet_converters')) {
            Schema::create('orion_planet_converters', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('planet_id')->unique();
                $table->unsignedInteger('user_id');
                $table->string('conversion_resource', 16)->nullable();
                $table->unsignedTinyInteger('conversion_rate_percent')->default(100);
                $table->unsignedInteger('last_converted_at')->default(0);
                $table->timestamps();

                $table->index('user_id');
                $table->index(['user_id', 'conversion_resource']);
                $table->foreign('planet_id')->references('id')->on('planets')->onDelete('cascade');
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('orion_control_buildings')) {
            Schema::create('orion_control_buildings', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->string('building_key', 64);
                $table->unsignedInteger('level')->default(0);
                $table->unsignedInteger('upgrading_planet_id')->nullable();
                $table->unsignedInteger('upgrade_started_at')->nullable();
                $table->unsignedInteger('upgrade_ends_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'building_key']);
                $table->index(['user_id', 'upgrade_ends_at']);
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->foreign('upgrading_planet_id')->references('id')->on('planets')->onDelete('set null');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orion_control_buildings');
        Schema::dropIfExists('orion_planet_converters');
        Schema::dropIfExists('orion_profiles');
    }
};
