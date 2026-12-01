<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Paid tracking for deposit refunds. An approved refund is a promise;
     * these columns record the actual payout — who sent it, when, and the
     * payment reference for reconciling against M-Pesa/bank statements.
     * Review columns record who signed off the deductions and why a
     * submission was sent back. The inspection link ties a refund to the
     * AI condition report generated from its deduction photos.
     */
    public function up(): void
    {
        Schema::table('deposit_refunds', function (Blueprint $table) {
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('paid_reference', 255)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('inspection_id')->nullable()->constrained('inspections')->nullOnDelete();
        });

        // The payout link declared on payments at creation time: its table
        // (deposit_refunds) only exists from this migration onward, so the
        // constraint lands here where MySQL can resolve it.
        Schema::table('payments', function (Blueprint $table) {
            $table->foreign('deposit_refund_id')->references('id')->on('deposit_refunds')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['deposit_refund_id']);
        });

        Schema::table('deposit_refunds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paid_by');
            $table->dropColumn('paid_at', 'paid_reference');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['reviewed_at', 'review_note']);
            $table->dropConstrainedForeignId('inspection_id');
        });
    }
};
