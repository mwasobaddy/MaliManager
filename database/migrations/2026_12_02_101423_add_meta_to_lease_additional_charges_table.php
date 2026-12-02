<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lease_additional_charges', function (Blueprint $table) {
            // Reading/rate provenance for metered charges; fixed extras leave it null.
            $table->json('meta')->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('lease_additional_charges', function (Blueprint $table) {
            $table->dropColumn('meta');
        });
    }
};
