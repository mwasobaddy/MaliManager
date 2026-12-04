<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_mpesa_settings', function (Blueprint $table) {
            $table->timestamp('c2b_registered_at')->nullable()->after('verified_at');
            $table->string('c2b_registration_status', 16)->nullable()->after('c2b_registered_at');
            $table->text('c2b_registration_message')->nullable()->after('c2b_registration_status');
            $table->string('c2b_confirmation_url')->nullable()->after('c2b_registration_message');
            $table->string('c2b_validation_url')->nullable()->after('c2b_confirmation_url');
        });
    }

    public function down(): void
    {
        Schema::table('organization_mpesa_settings', function (Blueprint $table) {
            $table->dropColumn([
                'c2b_registered_at',
                'c2b_registration_status',
                'c2b_registration_message',
                'c2b_confirmation_url',
                'c2b_validation_url',
            ]);
        });
    }
};
