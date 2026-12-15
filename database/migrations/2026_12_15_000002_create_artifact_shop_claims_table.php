<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('artifact_shop_claims')) {
            return;
        }

        Schema::create('artifact_shop_claims', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->unsignedTinyInteger('tier_id');
            $table->string('slot_type', 16); // 'standard' | 'bonus'
            $table->string('item_id', 64);
            $table->timestamp('claimed_at')->useCurrent();

            $table->unique(['user_id', 'tier_id', 'slot_type'], 'uniq_artifact_shop_user_tier_slot');
            $table->index('user_id', 'idx_artifact_shop_user');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artifact_shop_claims');
    }
};
