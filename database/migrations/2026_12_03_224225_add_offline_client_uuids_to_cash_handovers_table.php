<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_handovers', function (Blueprint $table) {
            // The exact queued payments included in the handover. When one
            // later reaches the server, it moves out of the offline bucket
            // instead of leaving the close overstated.
            $table->json('offline_client_uuids')->nullable()->after('offline_recorded_total');
        });
    }

    public function down(): void
    {
        Schema::table('cash_handovers', function (Blueprint $table) {
            $table->dropColumn('offline_client_uuids');
        });
    }
};
