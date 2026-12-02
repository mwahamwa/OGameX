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
            $table->json('daily_tasks')->nullable()->after('directives_chapters_collected');
            $table->string('daily_tasks_date', 10)->nullable()->after('daily_tasks');
            $table->integer('daily_tasks_points')->default(0)->after('daily_tasks_date');
            $table->json('daily_tasks_claimed_milestones')->nullable()->after('daily_tasks_points');
            $table->json('achievements')->nullable()->after('daily_tasks_claimed_milestones');
            $table->integer('achievement_points')->default(0)->after('achievements');
            $table->string('avatar_badge', 50)->nullable()->default('commander')->after('achievement_points');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'daily_tasks',
                'daily_tasks_date',
                'daily_tasks_points',
                'daily_tasks_claimed_milestones',
                'achievements',
                'achievement_points',
                'avatar_badge',
            ]);
        });
    }
};
