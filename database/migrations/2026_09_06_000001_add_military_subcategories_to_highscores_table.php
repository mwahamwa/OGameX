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
        if (Schema::hasColumn('highscores', 'military')) {
            Schema::table('highscores', function (Blueprint $table) {
                $table->renameColumn('military', 'military_built');
            });
        }

        Schema::table('highscores', function (Blueprint $table) {
            if (!Schema::hasColumn('highscores', 'military_destroyed')) {
                $table->bigInteger('military_destroyed')->default(0)->after('military_built');
            }
            if (!Schema::hasColumn('highscores', 'military_lost')) {
                $table->bigInteger('military_lost')->default(0)->after('military_destroyed');
            }
        });

        if (Schema::hasColumn('highscores', 'military_rank')) {
            Schema::table('highscores', function (Blueprint $table) {
                $table->renameColumn('military_rank', 'military_built_rank');
            });
        }

        Schema::table('highscores', function (Blueprint $table) {
            if (!Schema::hasColumn('highscores', 'military_destroyed_rank')) {
                $table->bigInteger('military_destroyed_rank')->nullable()->default(null)->after('military_built_rank');
            }
            if (!Schema::hasColumn('highscores', 'military_lost_rank')) {
                $table->bigInteger('military_lost_rank')->nullable()->default(null)->after('military_destroyed_rank');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('highscores', function (Blueprint $table) {
            if (Schema::hasColumn('highscores', 'military_built')) {
                $table->renameColumn('military_built', 'military');
            }
            if (Schema::hasColumn('highscores', 'military_built_rank')) {
                $table->renameColumn('military_built_rank', 'military_rank');
            }

            $columnsToDrop = [];
            foreach (['military_destroyed', 'military_lost', 'military_destroyed_rank', 'military_lost_rank'] as $col) {
                if (Schema::hasColumn('highscores', $col)) {
                    $columnsToDrop[] = $col;
                }
            }
            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
