<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meter_readings', function (Blueprint $table) {
            // A replaced meter starts again from zero; the reset flag keeps
            // that lower reading valid and visible in the trail.
            $table->boolean('is_reset')->default(false)->after('current_reading');
        });
    }

    public function down(): void
    {
        Schema::table('meter_readings', function (Blueprint $table) {
            $table->dropColumn('is_reset');
        });
    }
};
