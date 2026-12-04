<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owner_statement_deliveries', function (Blueprint $table) {
            $table->dropUnique('owner_statement_deliveries_month_unique');
            $table->string('channel', 16)->nullable()->after('share_id');
            $table->string('address', 255)->nullable()->after('channel');
            $table->unique(
                ['organization_id', 'property_id', 'year', 'month', 'channel', 'address'],
                'owner_stmt_delivery_recipient_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('owner_statement_deliveries', function (Blueprint $table) {
            $table->dropUnique('owner_stmt_delivery_recipient_unique');
            $table->dropColumn(['channel', 'address']);
            $table->unique(
                ['organization_id', 'property_id', 'year', 'month'],
                'owner_statement_deliveries_month_unique',
            );
        });
    }
};
