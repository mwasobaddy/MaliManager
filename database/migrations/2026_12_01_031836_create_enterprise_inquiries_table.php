<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Enterprise is a concierge tier: instead of one-tap checkout the
     * org asks for a call and ops provisions the isolated database and
     * custom domain by hand (see tenant:provision). One row per
     * request; ops triages by status.
     */
    public function up(): void
    {
        Schema::create('enterprise_inquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 32)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 16)->default('new');
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('enterprise_inquiries');
    }
};
