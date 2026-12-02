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
        if (!Schema::hasTable('user_items')) {
            Schema::create('user_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->index();
                $table->string('item_ref', 64)->index();
                $table->string('item_type', 64);
                $table->string('tier', 32)->default('bronze');
                $table->unsignedInteger('amount')->default(1);
                $table->timestamps();

                $table->unique(['user_id', 'item_ref']);
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('auctions')) {
            Schema::create('auctions', function (Blueprint $table) {
                $table->id();
                $table->string('item_ref', 64);
                $table->string('item_type', 64);
                $table->string('tier', 32)->default('bronze');
                $table->unsignedBigInteger('current_bid')->default(0);
                $table->unsignedInteger('highest_bidder_user_id')->nullable()->index();
                $table->string('highest_bidder_name', 128)->nullable();
                $table->dateTime('start_time');
                $table->dateTime('end_time')->index();
                $table->boolean('is_finished')->default(false)->index();
                $table->timestamps();

                $table->foreign('highest_bidder_user_id')->references('id')->on('users')->onDelete('set null');
            });
        }

        if (!Schema::hasTable('auction_bids')) {
            Schema::create('auction_bids', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('auction_id')->index();
                $table->unsignedInteger('user_id')->index();
                $table->unsignedInteger('planet_id')->nullable();
                $table->unsignedBigInteger('metal_bid')->default(0);
                $table->unsignedBigInteger('crystal_bid')->default(0);
                $table->unsignedBigInteger('deuterium_bid')->default(0);
                $table->unsignedBigInteger('total_bid_value')->default(0);
                $table->dateTime('bid_time');
                $table->timestamps();

                $table->foreign('auction_id')->references('id')->on('auctions')->onDelete('cascade');
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('import_exports')) {
            Schema::create('import_exports', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->index();
                $table->date('date')->index();
                $table->string('item_ref', 64);
                $table->string('item_type', 64);
                $table->string('tier', 32)->default('bronze');
                $table->unsignedBigInteger('cost_metal')->default(0);
                $table->unsignedBigInteger('cost_crystal')->default(0);
                $table->unsignedBigInteger('cost_deuterium')->default(0);
                $table->boolean('is_bought')->default(false);
                $table->unsignedTinyInteger('reroll_count')->default(0);
                $table->timestamps();

                $table->unique(['user_id', 'date']);
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('import_exports');
        Schema::dropIfExists('auction_bids');
        Schema::dropIfExists('auctions');
        Schema::dropIfExists('user_items');
    }
};
