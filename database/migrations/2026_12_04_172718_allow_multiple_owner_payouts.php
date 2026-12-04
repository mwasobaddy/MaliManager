<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owner_payouts', function (Blueprint $table) {
            $table->index(
                ['property_id', 'year', 'month', 'currency'],
                'owner_payouts_month_currency_idx',
            );
        });

        Schema::table('owner_payouts', function (Blueprint $table) {
            $table->dropUnique('owner_payouts_month_currency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('owner_payouts', function (Blueprint $table) {
            $table->unique(
                ['property_id', 'year', 'month', 'currency'],
                'owner_payouts_month_currency_unique',
            );
        });

        Schema::table('owner_payouts', function (Blueprint $table) {
            $table->dropIndex('owner_payouts_month_currency_idx');
        });
    }
};
