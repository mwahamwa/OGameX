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
        Schema::create('planet_active_items', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('planet_id');
            $table->unsignedInteger('user_id');
            $table->string('item_ref');
            $table->string('item_type');
            $table->string('tier')->nullable();
            $table->integer('percentage')->default(0);
            $table->integer('time_start');
            $table->integer('time_end');
            $table->timestamps();

            $table->foreign('planet_id')->references('id')->on('planets')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['planet_id', 'time_end']);
            $table->index(['user_id', 'time_end']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('planet_active_items');
    }
};
