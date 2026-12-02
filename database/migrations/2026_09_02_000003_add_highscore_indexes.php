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
            $table->unique('player_id');
            $table->index('general');
            $table->index('economy');
            $table->index('research');
            $table->index('military');
            $table->index('general_rank');
            $table->index('economy_rank');
            $table->index('research_rank');
            $table->index('military_rank');
        });

        Schema::table('alliance_highscores', function (Blueprint $table) {
            $table->index('general_rank');
            $table->index('economy_rank');
            $table->index('research_rank');
            $table->index('military_rank');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('highscores', function (Blueprint $table) {
            $table->dropUnique(['player_id']);
            $table->dropIndex(['general']);
            $table->dropIndex(['economy']);
            $table->dropIndex(['research']);
            $table->dropIndex(['military']);
            $table->dropIndex(['general_rank']);
            $table->dropIndex(['economy_rank']);
            $table->dropIndex(['research_rank']);
            $table->dropIndex(['military_rank']);
        });

        Schema::table('alliance_highscores', function (Blueprint $table) {
            $table->dropIndex(['general_rank']);
            $table->dropIndex(['economy_rank']);
            $table->dropIndex(['research_rank']);
            $table->dropIndex(['military_rank']);
        });
    }
};
