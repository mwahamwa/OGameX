<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::dropIfExists('alliance_pacts');
        Schema::dropIfExists('alliance_wars');

        Schema::create('alliance_wars', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attacker_alliance_id');
            $table->unsignedBigInteger('defender_alliance_id');
            $table->string('status', 32)->default('active'); // active, ceasefire_requested_by_attacker, ceasefire_requested_by_defender, peace_agreed, ended
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('attacker_damage_points')->default(0);
            $table->unsignedBigInteger('defender_damage_points')->default(0);
            $table->double('attacker_raided_metal', 16, 2)->default(0);
            $table->double('attacker_raided_crystal', 16, 2)->default(0);
            $table->double('attacker_raided_deuterium', 16, 2)->default(0);
            $table->double('defender_raided_metal', 16, 2)->default(0);
            $table->double('defender_raided_crystal', 16, 2)->default(0);
            $table->double('defender_raided_deuterium', 16, 2)->default(0);
            $table->unsignedInteger('battles_count')->default(0);
            $table->unsignedBigInteger('winner_alliance_id')->nullable();
            $table->timestamp('declared_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->foreign('attacker_alliance_id')->references('id')->on('alliances')->cascadeOnDelete();
            $table->foreign('defender_alliance_id')->references('id')->on('alliances')->cascadeOnDelete();
            $table->foreign('winner_alliance_id')->references('id')->on('alliances')->nullOnDelete();

            $table->index(['attacker_alliance_id', 'status']);
            $table->index(['defender_alliance_id', 'status']);
        });

        Schema::create('alliance_pacts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('alliance_1_id');
            $table->unsignedBigInteger('alliance_2_id');
            $table->string('type', 32); // nap, defense
            $table->string('status', 32)->default('pending'); // pending, active, rejected, cancelled
            $table->unsignedBigInteger('initiated_by_alliance_id');
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->foreign('alliance_1_id')->references('id')->on('alliances')->cascadeOnDelete();
            $table->foreign('alliance_2_id')->references('id')->on('alliances')->cascadeOnDelete();
            $table->foreign('initiated_by_alliance_id')->references('id')->on('alliances')->cascadeOnDelete();

            $table->index(['alliance_1_id', 'alliance_2_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('alliance_pacts');
        Schema::dropIfExists('alliance_wars');
    }
};
