<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_handovers', function (Blueprint $table) {
            // Cash the caretaker recorded offline that had not reached the
            // server when they closed the day. Included in expected and
            // recorded totals, and kept separately for the owner's trail.
            $table->decimal('offline_cash_total', 14, 2)->default(0)->after('recorded_total');
            $table->decimal('offline_recorded_total', 14, 2)->default(0)->after('offline_cash_total');
            $table->unsignedInteger('offline_payment_count')->default(0)->after('payment_count');
        });
    }

    public function down(): void
    {
        Schema::table('cash_handovers', function (Blueprint $table) {
            $table->dropColumn([
                'offline_cash_total',
                'offline_recorded_total',
                'offline_payment_count',
            ]);
        });
    }
};
