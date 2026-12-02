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
            $table->integer('honor_points')->default(0)->after('character_class');
        });

        Schema::table('highscores', function (Blueprint $table) {
            $table->integer('honor_points')->default(0)->after('military_rank');
            $table->integer('honor_rank')->nullable()->after('honor_points');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('honor_points');
        });

        Schema::table('highscores', function (Blueprint $table) {
            $table->dropColumn(['honor_points', 'honor_rank']);
        });
    }
};
