<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable()->index();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            // The lease episode being paid for. occupant_id is denormalized so
            // a receipt can be rendered even if the lease is later ended.
            // Nullable: unmatched M-Pesa C2B receipts sit in suspense
            // (status pending) until the auto-match engine links a lease.
            $table->foreignId('lease_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('occupant_id')->nullable()->constrained()->nullOnDelete();

            // Safaricom C2B TransID. Unique so a retried callback can never
            // double-post; duplicates resolve to the existing row.
            $table->string('mpesa_receipt')->nullable()->unique();
            // Payout rows created when a deposit refund is marked paid. The
            // foreign key lives in the 2026-11-25 paid-tracking migration:
            // deposit_refunds does not exist yet when this table is
            // created, and MySQL refuses forward references.
            $table->foreignId('deposit_refund_id')->nullable();

            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('KES');
            $table->date('paid_on');

            // Rent period this payment covers (optional).
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();

            $table->string('method')->default('cash');
            $table->string('reference')->nullable();
            $table->string('status')->default('received');

            // What the money is for. Deposits are held, not earned: they are
            // excluded from arrears math until a refund decision moves them.
            // Phase B allocates rent/utility/fee payments against invoices.
            $table->string('type')->default('rent');
            $table->text('notes')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'paid_on']);
            $table->index(['organization_id', 'status']);
            $table->index(['lease_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
