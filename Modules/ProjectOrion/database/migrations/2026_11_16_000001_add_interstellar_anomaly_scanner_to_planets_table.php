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
        Schema::table('planets', function (Blueprint $table): void {
            if (!Schema::hasColumn('planets', 'interstellar_anomaly_scanner')) {
                $table->integer('interstellar_anomaly_scanner')->default(0)->after('ship_architect');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('planets', function (Blueprint $table): void {
            if (Schema::hasColumn('planets', 'interstellar_anomaly_scanner')) {
                $table->dropColumn('interstellar_anomaly_scanner');
            }
        });
    }
};
