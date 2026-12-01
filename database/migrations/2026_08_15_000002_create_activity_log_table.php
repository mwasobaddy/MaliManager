<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable()->index();
            $table->string('log_name')->nullable()->index();
            $table->text('description');
            $table->nullableMorphs('subject', 'subject');
            $table->string('event')->nullable();
            $table->nullableMorphs('causer', 'causer');
            $table->json('attribute_changes')->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            // Tamper-evident chain: each row hashes its content plus the
            // previous row's hash. Rows are append-only (the model refuses
            // updates and deletes), so a missing link proves interference.
            $table->string('hash', 64)->nullable();
            $table->string('prev_hash', 64)->nullable();
            $table->timestamps();

            // The audit listing filters by tenant and orders by recency.
            $table->index(['tenant_id', 'created_at'], 'activity_log_tenant_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
    }
};
