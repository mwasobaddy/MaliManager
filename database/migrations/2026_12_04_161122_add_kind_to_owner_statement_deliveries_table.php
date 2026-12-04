<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owner_statement_deliveries', function (Blueprint $table) {
            $table->string('kind', 16)->default('property')->after('organization_id');
            $table->unsignedBigInteger('property_id')->nullable()->change();
            $table->index('kind', 'owner_stmt_delivery_kind_idx');
        });
    }

    public function down(): void
    {
        Schema::table('owner_statement_deliveries', function (Blueprint $table) {
            $table->dropIndex('owner_stmt_delivery_kind_idx');
            $table->dropColumn('kind');
        });
    }
};
