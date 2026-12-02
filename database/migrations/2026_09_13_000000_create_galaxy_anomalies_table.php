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
        Schema::create('galaxy_anomalies', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('galaxy');
            $table->unsignedSmallInteger('system');
            $table->unsignedTinyInteger('position')->default(16);
            $table->string('type', 32); // ancient_wreckage, solar_flare, ion_storm, gravitational_rift
            $table->unsignedTinyInteger('intensity')->default(50);
            $table->json('properties')->nullable();
            $table->boolean('is_depleted')->default(false);
            $table->unsignedInteger('discovered_by_user_id')->nullable();
            $table->timestamp('starts_at')->useCurrent();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->foreign('discovered_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['galaxy', 'system', 'expires_at']);
            $table->index(['type', 'is_depleted']);
            $table->index('expires_at');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('galaxy_anomalies');
    }
};
