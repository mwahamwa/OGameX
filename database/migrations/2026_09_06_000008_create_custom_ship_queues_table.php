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
        Schema::create('custom_ship_queues', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('planet_id')->index();
            $table->unsignedInteger('blueprint_id')->index();
            $table->bigInteger('amount')->default(1);
            $table->integer('time_duration')->default(0);
            $table->integer('time_start')->default(0);
            $table->integer('time_end')->default(0);
            $table->integer('time_progress')->default(0);
            $table->boolean('processed')->default(false)->index();
            $table->timestamps();

            $table->foreign('planet_id')->references('id')->on('planets')->onDelete('cascade');
            $table->foreign('blueprint_id')->references('id')->on('custom_ship_blueprints')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custom_ship_queues');
    }
};
