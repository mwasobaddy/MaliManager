<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->timestamp('acknowledged_at')->nullable()->after('report_generated_at');
            $table->string('acknowledged_by_name')->nullable()->after('acknowledged_at');
            $table->text('acknowledgement_notes')->nullable()->after('acknowledged_by_name');
        });
    }

    public function down(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->dropColumn(['acknowledged_at', 'acknowledged_by_name', 'acknowledgement_notes']);
        });
    }
};
