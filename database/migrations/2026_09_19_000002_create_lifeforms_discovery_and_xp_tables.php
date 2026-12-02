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
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'lifeform_xp')) {
                $table->json('lifeform_xp')->nullable()->after('lifeform_discoveries');
            }
        });

        Schema::create('lifeform_discovery_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->unsignedTinyInteger('galaxy');
            $table->unsignedSmallInteger('system');
            $table->unsignedTinyInteger('position');
            $table->string('result_type', 32);
            $table->unsignedInteger('amount')->default(0);
            $table->unsignedTinyInteger('discovered_species')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->index(['user_id', 'created_at']);
            $table->index(['galaxy', 'system', 'position', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lifeform_discovery_logs');

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'lifeform_xp')) {
                $table->dropColumn('lifeform_xp');
            }
        });
    }
};
