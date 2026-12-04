<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspection_report_deliveries', function (Blueprint $table) {
            $table->string('run_id', 26)->nullable()->after('inspection_id');
            $table->index('run_id', 'inspection_report_deliveries_run_idx');
        });
    }

    public function down(): void
    {
        Schema::table('inspection_report_deliveries', function (Blueprint $table) {
            $table->dropIndex('inspection_report_deliveries_run_idx');
            $table->dropColumn('run_id');
        });
    }
};
