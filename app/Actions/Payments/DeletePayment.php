<?php

namespace App\Actions\Payments;

use App\Actions\PaymentPlans\RecomputePaymentPlan;
use App\Actions\Payments\Concerns\PaymentHelpers;
use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Services\Service;

class DeletePayment extends Service
{
    use PaymentHelpers;

    public function handle(Payment $payment): void
    {
        $leaseId = $payment->lease_id;

        $this->transaction(function () use ($payment) {
            $this->delete($payment);
        });

        if ($leaseId !== null) {
            PaymentPlan::query()
                ->where('lease_id', $leaseId)
                ->whereIn('status', [PaymentPlan::STATUS_ACTIVE, PaymentPlan::STATUS_COMPLETED])
                ->get()
                ->each(fn (PaymentPlan $plan) => app(RecomputePaymentPlan::class)->handle($plan));
        }
    }
}
