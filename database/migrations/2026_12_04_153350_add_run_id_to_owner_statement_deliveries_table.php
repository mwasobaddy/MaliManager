<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owner_statement_deliveries', function (Blueprint $table) {
            $table->string('run_id', 26)->nullable()->after('month');
            $table->index('run_id', 'owner_stmt_delivery_run_idx');
        });

        DB::table('owner_statement_deliveries')
            ->whereNull('run_id')
            ->update(['run_id' => 'legacy']);

        Schema::table('owner_statement_deliveries', function (Blueprint $table) {
            $table->dropUnique('owner_stmt_delivery_recipient_unique');
            $table->unique(
                ['organization_id', 'property_id', 'year', 'month', 'channel', 'address', 'run_id'],
                'owner_stmt_delivery_run_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('owner_statement_deliveries', function (Blueprint $table) {
            $table->dropUnique('owner_stmt_delivery_run_unique');
            $table->dropIndex('owner_stmt_delivery_run_idx');
            $table->dropColumn('run_id');
            $table->unique(
                ['organization_id', 'property_id', 'year', 'month', 'channel', 'address'],
                'owner_stmt_delivery_recipient_unique',
            );
        });
    }
};
