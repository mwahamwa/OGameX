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
        Schema::dropIfExists('planet_lifeforms');

        Schema::create('planet_lifeforms', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('planet_id')->unique();
            $table->unsignedTinyInteger('lifeform_type')->default(0)->comment('0=None, 1=Humans, 2=Rocktal, 3=Mechas, 4=Kaelesh');
            $table->unsignedBigInteger('population')->default(0);
            $table->bigInteger('food')->default(0);
            $table->unsignedBigInteger('experience_points')->default(0);
            $table->json('buildings')->nullable();
            $table->json('techs')->nullable();
            $table->timestamps();

            $table->foreign('planet_id')->references('id')->on('planets')->onDelete('cascade');
        });

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'artifacts')) {
                $table->unsignedInteger('artifacts')->default(0)->after('avatar_badge');
            }
            if (!Schema::hasColumn('users', 'lifeform_discoveries')) {
                $table->json('lifeform_discoveries')->nullable()->after('artifacts');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('planet_lifeforms');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['artifacts', 'lifeform_discoveries']);
        });
    }
};
