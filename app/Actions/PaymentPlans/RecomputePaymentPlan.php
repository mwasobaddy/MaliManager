<?php

declare(strict_types=1);

namespace App\Actions\PaymentPlans;

use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Models\PaymentPlanInstallment;
use App\Services\Service;

/**
 * Rebuild a plan's instalment allocations from the payments recorded since
 * the plan was created. Creating a payment can allocate incrementally;
 * deleting or editing one needs a clean recompute so the schedule cannot
 * drift from the payment list.
 */
class RecomputePaymentPlan extends Service
{
    public function handle(PaymentPlan $plan): PaymentPlan
    {
        return $this->transaction(function () use ($plan): PaymentPlan {
            $plan->load('installments');

            foreach ($plan->installments as $installment) {
                $installment->fill([
                    'paid_amount' => '0.00',
                    'status' => PaymentPlanInstallment::STATUS_PENDING,
                ]);
                $this->save($installment);
            }

            $remaining = number_format((float) $plan->total_amount, 2, '.', '');
            $payments = Payment::query()
                ->where('lease_id', $plan->lease_id)
                ->where('status', 'received')
                ->where('type', '!=', 'deposit')
                ->where('created_at', '>=', $plan->created_at)
                ->orderBy('paid_on')
                ->orderBy('id')
                ->get(['amount']);

            foreach ($payments as $payment) {
                if (bccomp($remaining, '0', 2) !== 1) {
                    break;
                }

                $available = number_format((float) $payment->amount, 2, '.', '');

                foreach ($plan->installments as $installment) {
                    if (bccomp($available, '0', 2) !== 1 || bccomp($remaining, '0', 2) !== 1) {
                        break;
                    }

                    $open = bcsub((string) $installment->amount, (string) $installment->paid_amount, 2);

                    if (bccomp($open, '0', 2) !== 1) {
                        continue;
                    }

                    $applied = bccomp($available, $open, 2) === -1 ? $available : $open;
                    $paid = bcadd((string) $installment->paid_amount, $applied, 2);
                    $available = bcsub($available, $applied, 2);
                    $remaining = bcsub($remaining, $applied, 2);

                    $installment->fill([
                        'paid_amount' => $paid,
                        'status' => bccomp($paid, (string) $installment->amount, 2) === 0
                            ? PaymentPlanInstallment::STATUS_PAID
                            : PaymentPlanInstallment::STATUS_PARTIAL,
                    ]);
                    $this->save($installment);
                }
            }

            $plan->refresh()->load('installments');
            $complete = $plan->installments->every(
                fn (PaymentPlanInstallment $installment): bool => $installment->status === PaymentPlanInstallment::STATUS_PAID,
            );

            $plan->fill([
                'status' => $complete
                    ? PaymentPlan::STATUS_COMPLETED
                    : ($plan->status === PaymentPlan::STATUS_CANCELLED ? PaymentPlan::STATUS_CANCELLED : PaymentPlan::STATUS_ACTIVE),
            ]);
            $this->save($plan);

            return $plan->refresh();
        });
    }
}
