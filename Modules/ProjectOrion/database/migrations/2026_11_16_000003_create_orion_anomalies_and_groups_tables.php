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
        if (!Schema::hasTable('orion_groups')) {
            Schema::create('orion_groups', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('leader_user_id');
                $table->unsignedInteger('planet_id')->nullable();
                $table->string('name', 64);
                $table->string('invite_code', 16)->unique();
                $table->unsignedTinyInteger('max_members')->default(2);
                $table->string('status', 16)->default('active');
                $table->timestamps();

                $table->index(['leader_user_id', 'status']);
                $table->foreign('leader_user_id')->references('id')->on('users')->onDelete('cascade');
                $table->foreign('planet_id')->references('id')->on('planets')->onDelete('set null');
            });
        }

        if (!Schema::hasTable('orion_group_members')) {
            Schema::create('orion_group_members', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('group_id');
                $table->unsignedInteger('user_id');
                $table->unsignedInteger('planet_id')->nullable();
                $table->json('committed_ships')->nullable();
                $table->string('role', 16)->default('member');
                $table->timestamp('joined_at')->nullable();
                $table->timestamps();

                $table->unique(['group_id', 'user_id']);
                $table->index('user_id');
                $table->foreign('group_id')->references('id')->on('orion_groups')->onDelete('cascade');
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->foreign('planet_id')->references('id')->on('planets')->onDelete('set null');
            });
        }

        if (!Schema::hasTable('orion_anomalies')) {
            Schema::create('orion_anomalies', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->unsignedBigInteger('group_id')->nullable();
                $table->unsignedSmallInteger('galaxy');
                $table->unsignedSmallInteger('system');
                $table->unsignedTinyInteger('position')->default(16);
                $table->unsignedSmallInteger('level')->default(1);
                $table->string('mode', 8)->default('pve');
                $table->string('mission_archetype', 32);
                $table->unsignedTinyInteger('total_waves')->default(1);
                $table->unsignedTinyInteger('current_wave')->default(1);
                $table->string('status', 24)->default('discovered');
                $table->json('waves_payload');
                $table->json('rewards_payload');
                $table->double('scan_lithium_cost')->default(0);
                $table->double('claim_lithium_cost')->default(0);
                $table->json('active_fleet_ships')->nullable();
                $table->unsignedInteger('active_planet_id')->nullable();
                $table->unsignedInteger('active_user_id')->nullable();
                $table->timestamp('wave_resolves_at')->nullable();
                $table->timestamp('expires_at');
                $table->timestamps();

                $table->index(['user_id', 'status']);
                $table->index(['mode', 'status', 'expires_at']);
                $table->index(['galaxy', 'system', 'status']);
                $table->index(['status', 'wave_resolves_at']);
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->foreign('group_id')->references('id')->on('orion_groups')->onDelete('set null');
                $table->foreign('active_planet_id')->references('id')->on('planets')->onDelete('set null');
                $table->foreign('active_user_id')->references('id')->on('users')->onDelete('set null');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orion_anomalies');
        Schema::dropIfExists('orion_group_members');
        Schema::dropIfExists('orion_groups');
    }
};
