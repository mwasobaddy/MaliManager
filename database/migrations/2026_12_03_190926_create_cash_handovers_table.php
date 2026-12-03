<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A caretaker's daily close: what the system says they collected
        // in cash, what they counted, and the note that explains a gap.
        // One row per caretaker per day; the owner acknowledges it.
        Schema::create('cash_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('handover_date');
            $table->decimal('expected_total', 14, 2)->default(0);
            $table->decimal('recorded_total', 14, 2)->default(0);
            $table->decimal('counted_total', 14, 2)->default(0);
            $table->decimal('discrepancy', 14, 2)->default(0);
            $table->unsignedInteger('payment_count')->default(0);
            $table->text('note')->nullable();
            $table->string('status', 16)->default('submitted');
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'user_id', 'handover_date']);
            $table->index(['organization_id', 'handover_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_handovers');
    }
};
