<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('currency', 3);
            $table->decimal('amount', 14, 2);
            $table->string('method', 32);
            $table->string('reference')->nullable();
            $table->string('status', 16)->default('paid');
            $table->date('paid_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['property_id', 'year', 'month', 'currency'], 'owner_payouts_month_currency_unique');
            $table->index(['organization_id', 'year', 'month', 'status'], 'owner_payouts_month_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_payouts');
    }
};
