<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_statement_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->foreignId('share_id')->nullable()->constrained('document_shares')->nullOnDelete();
            $table->json('recipients')->nullable();
            $table->string('status', 16)->default('queued');
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'property_id', 'year', 'month'], 'owner_statement_deliveries_month_unique');
            $table->index(['organization_id', 'year', 'month', 'status'], 'owner_statement_deliveries_month_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_statement_deliveries');
    }
};
