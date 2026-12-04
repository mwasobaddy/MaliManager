<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meter_service_overrides', function (Blueprint $table) {
            $table->boolean('is_active')->nullable()->after('default_rate');
        });
    }

    public function down(): void
    {
        Schema::table('meter_service_overrides', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
