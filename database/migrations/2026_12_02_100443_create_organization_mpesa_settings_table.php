<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_mpesa_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('environment', 10)->default('sandbox');
            $table->string('shortcode', 20);
            $table->string('shortcode_type', 10)->default('paybill');
            $table->text('consumer_key');
            $table->text('consumer_secret');
            $table->text('passkey');
            $table->string('status', 20)->default('active');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_mpesa_settings');
    }
};
