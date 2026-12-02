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
        Schema::create('expedition_depletions', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('galaxy');
            $table->unsignedSmallInteger('system');
            $table->unsignedInteger('visits_count')->default(0);
            $table->unsignedInteger('last_visit_at')->default(0);
            $table->timestamps();

            $table->unique(['galaxy', 'system'], 'exp_depletions_galaxy_system_unique');
            $table->index('last_visit_at', 'exp_depletions_last_visit_at_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('expedition_depletions');
    }
};
