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
        // 1. Add lifeform score and rank to highscores table
        Schema::table('highscores', function (Blueprint $table) {
            if (!Schema::hasColumn('highscores', 'lifeform')) {
                $table->bigInteger('lifeform')->default(0)->after('honor_points');
            }
            if (!Schema::hasColumn('highscores', 'lifeform_rank')) {
                $table->bigInteger('lifeform_rank')->nullable()->default(null)->after('honor_rank');
            }
            $table->index('lifeform');
            $table->index('lifeform_rank');
        });

        // 2. Add lifeform and honor columns to alliance_highscores table
        Schema::table('alliance_highscores', function (Blueprint $table) {
            if (!Schema::hasColumn('alliance_highscores', 'lifeform')) {
                $table->bigInteger('lifeform')->default(0)->after('military');
            }
            if (!Schema::hasColumn('alliance_highscores', 'lifeform_rank')) {
                $table->integer('lifeform_rank')->nullable()->default(null)->after('military_built_rank');
            }
            if (!Schema::hasColumn('alliance_highscores', 'honor_points')) {
                $table->bigInteger('honor_points')->default(0)->after('lifeform');
            }
            if (!Schema::hasColumn('alliance_highscores', 'honor_rank')) {
                $table->integer('honor_rank')->nullable()->default(null)->after('lifeform_rank');
            }
            $table->index('lifeform');
            $table->index('lifeform_rank');
        });

        // 3. Add alliance_class to alliances table
        Schema::table('alliances', function (Blueprint $table) {
            if (!Schema::hasColumn('alliances', 'alliance_class')) {
                $table->unsignedTinyInteger('alliance_class')->default(0)->after('is_open')->comment('0=None, 1=Warrior, 2=Trader, 3=Researcher');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('alliances', function (Blueprint $table) {
            if (Schema::hasColumn('alliances', 'alliance_class')) {
                $table->dropColumn('alliance_class');
            }
        });

        Schema::table('alliance_highscores', function (Blueprint $table) {
            $table->dropIndex(['lifeform']);
            $table->dropIndex(['lifeform_rank']);
            $table->dropColumn(['lifeform', 'lifeform_rank', 'honor_points', 'honor_rank']);
        });

        Schema::table('highscores', function (Blueprint $table) {
            $table->dropIndex(['lifeform']);
            $table->dropIndex(['lifeform_rank']);
            $table->dropColumn(['lifeform', 'lifeform_rank']);
        });
    }
};
