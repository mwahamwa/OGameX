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
        Schema::create('hall_of_fame_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('battle_report_id')->unique();
            $table->unsignedBigInteger('units_destroyed_total')->default(0);
            $table->unsignedBigInteger('units_destroyed_attacker')->default(0);
            $table->unsignedBigInteger('units_destroyed_defender')->default(0);
            $table->unsignedBigInteger('debris_metal')->default(0);
            $table->unsignedBigInteger('debris_crystal')->default(0);
            $table->unsignedBigInteger('debris_total')->default(0);
            $table->unsignedBigInteger('loot_metal')->default(0);
            $table->unsignedBigInteger('loot_crystal')->default(0);
            $table->unsignedBigInteger('loot_deuterium')->default(0);
            $table->unsignedBigInteger('loot_total')->default(0);
            $table->string('combat_type', 32)->default('attack_solo'); // attack_solo, attack_acs, acs_defend, moon_destruction
            $table->unsignedTinyInteger('tier')->default(1); // 1 = Escarmouche, 2 = Bataille, 3 = Stratégique, 4 = Dévastation, 5 = Légendaire
            $table->json('attacker_user_ids');
            $table->json('defender_user_ids');
            $table->json('attacker_names');
            $table->json('defender_names');
            $table->json('attacker_alliances')->nullable();
            $table->json('defender_alliances')->nullable();
            $table->unsignedSmallInteger('coordinates_galaxy');
            $table->unsignedSmallInteger('coordinates_system');
            $table->unsignedTinyInteger('coordinates_position');
            $table->unsignedTinyInteger('planet_type')->default(1);
            $table->timestamp('battle_date')->useCurrent();
            $table->timestamps();

            $table->foreign('battle_report_id')->references('id')->on('battle_reports')->onDelete('cascade');
            $table->index('units_destroyed_total');
            $table->index('battle_date');
            $table->index('tier');
            $table->index('combat_type');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('hall_of_fame_entries');
    }
};
