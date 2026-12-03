<?php

declare(strict_types=1);

namespace App\Actions\PaymentPlans;

use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Models\PaymentPlanInstallment;
use App\Services\Service;

/**
 * Apply a received payment to the active plan's oldest unpaid instalment
 * first. The plan never changes arrears; it only shows how the balance is
 * being cleared.
 */
class AllocatePaymentToPlan extends Service
{
    public function handle(Payment $payment): void
    {
        if ($payment->lease_id === null || $payment->status !== 'received' || $payment->type === 'deposit') {
            return;
        }

        $plan = PaymentPlan::query()
            ->where('lease_id', $payment->lease_id)
            ->where('status', PaymentPlan::STATUS_ACTIVE)
            ->with('installments')
            ->first();

        if ($plan === null) {
            return;
        }

        $remaining = number_format((float) $payment->amount, 2, '.', '');

        $this->transaction(function () use ($plan, &$remaining): void {
            foreach ($plan->installments as $installment) {
                if (bccomp($remaining, '0', 2) !== 1) {
                    break;
                }

                if ($installment->status === PaymentPlanInstallment::STATUS_PAID) {
                    continue;
                }

                $open = bcsub((string) $installment->amount, (string) $installment->paid_amount, 2);
                $applied = bccomp($remaining, $open, 2) === -1 ? $remaining : $open;

                $paid = bcadd((string) $installment->paid_amount, $applied, 2);
                $remaining = bcsub($remaining, $applied, 2);

                $status = bccomp($paid, (string) $installment->amount, 2) === 0
                    ? PaymentPlanInstallment::STATUS_PAID
                    : PaymentPlanInstallment::STATUS_PARTIAL;

                $installment->fill([
                    'paid_amount' => $paid,
                    'status' => $status,
                ]);
                $this->save($installment);
            }

            $plan->refresh()->load('installments');

            if ($plan->installments->every(fn (PaymentPlanInstallment $installment): bool => $installment->status === PaymentPlanInstallment::STATUS_PAID)) {
                $plan->fill(['status' => PaymentPlan::STATUS_COMPLETED]);
                $this->save($plan);
            }
        });
    }
}
