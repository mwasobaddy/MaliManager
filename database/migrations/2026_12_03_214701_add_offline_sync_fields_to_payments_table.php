<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // Client-generated idempotency key for a cash payment. A retry
            // (offline replay, double tap, flaky network) resolves to the
            // same row instead of posting the money twice.
            $table->uuid('client_uuid')->nullable()->after('id');
            // When the payment was entered without a connection. `created_at`
            // is when the server actually accepted it (the sync time).
            $table->timestamp('recorded_offline_at')->nullable()->after('paid_on');

            $table->unique(['organization_id', 'client_uuid']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'client_uuid']);
            $table->dropColumn(['client_uuid', 'recorded_offline_at']);
        });
    }
};
