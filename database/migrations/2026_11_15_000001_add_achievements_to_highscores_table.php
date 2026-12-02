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
        Schema::table('highscores', function (Blueprint $table) {
            if (!Schema::hasColumn('highscores', 'achievements')) {
                $table->bigInteger('achievements')->default(0)->after('lifeform');
                $table->index('achievements');
            }
            if (!Schema::hasColumn('highscores', 'achievements_rank')) {
                $table->bigInteger('achievements_rank')->nullable()->default(null)->after('lifeform_rank');
                $table->index('achievements_rank');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('highscores', function (Blueprint $table) {
            if (Schema::hasColumn('highscores', 'achievements')) {
                $table->dropIndex(['achievements']);
                $table->dropColumn('achievements');
            }
            if (Schema::hasColumn('highscores', 'achievements_rank')) {
                $table->dropIndex(['achievements_rank']);
                $table->dropColumn('achievements_rank');
            }
        });
    }
};
