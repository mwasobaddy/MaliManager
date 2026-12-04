<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 16)->default('bank');
            $table->date('statement_date');
            $table->string('description')->nullable();
            $table->string('reference')->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3);
            $table->string('status', 16)->default('unmatched');
            $table->foreignId('matched_payout_id')->nullable()->constrained('owner_payouts')->nullOnDelete();
            $table->unsignedTinyInteger('match_score')->default(0);
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'currency', 'amount']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
    }
};
