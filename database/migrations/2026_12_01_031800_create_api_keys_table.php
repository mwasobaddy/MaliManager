<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Partner API keys for the versioned listings API. Only the hash is
     * stored — the plaintext is shown once at creation. Quotas reset on
     * a rolling daily window tracked by `quota_used_since`.
     */
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('prefix', 16)->index();
            $table->string('token_hash', 64)->unique();
            $table->json('scopes');
            $table->unsignedInteger('quota_per_day')->default(1000);
            $table->unsignedInteger('quota_used')->default(0);
            $table->timestamp('quota_used_since')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['revoked_at', 'expires_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_keys');
    }
};
