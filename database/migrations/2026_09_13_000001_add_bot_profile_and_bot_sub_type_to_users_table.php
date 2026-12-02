<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('bot_profile', 32)->nullable()->default('MINEUR')->after('is_bot');
            $table->string('bot_sub_type', 32)->nullable()->default('EQUILIBRE')->after('bot_profile');
        });

        // Attribution rétroactive équilibrée pour tous les bots existants (9 combinaisons)
        $profiles = ['MINEUR', 'RAIDEUR', 'SCIENTIFIQUE'];
        $subTypes = ['DEFENSIF', 'EQUILIBRE', 'OFFENSIF'];

        $existingBots = DB::table('users')->where('is_bot', true)->orderBy('id', 'asc')->get();

        foreach ($existingBots as $index => $bot) {
            $profile = $profiles[$index % 3];
            $subType = $subTypes[intdiv($index, 3) % 3];

            DB::table('users')->where('id', $bot->id)->update([
                'bot_profile' => $profile,
                'bot_sub_type' => $subType,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['bot_profile', 'bot_sub_type']);
        });
    }
};
