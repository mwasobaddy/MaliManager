<?php

namespace App\Support;

use App\Models\PaymentPlan;
use App\Models\PaymentPlanInstallment;

class PaymentPlanPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(PaymentPlan $plan): array
    {
        $plan->loadMissing('installments');

        $paid = $plan->installments
            ->filter(fn (PaymentPlanInstallment $installment): bool => $installment->status === PaymentPlanInstallment::STATUS_PAID)
            ->count();
        $next = $plan->installments
            ->first(fn (PaymentPlanInstallment $installment): bool => $installment->status !== PaymentPlanInstallment::STATUS_PAID);

        return [
            'id' => $plan->id,
            'total_amount' => $plan->total_amount,
            'paid_amount' => $plan->paidTotal(),
            'remaining' => $plan->remainingTotal(),
            'currency' => $plan->currency,
            'installments_count' => $plan->installments_count,
            'paid_count' => $paid,
            'status' => $plan->status,
            'note' => $plan->note,
            'next_due' => $next?->due_on?->toDateString(),
            'next_amount' => $next?->remaining(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function schedule(PaymentPlan $plan): array
    {
        $plan->loadMissing('installments');

        return $plan->installments
            ->map(fn (PaymentPlanInstallment $installment): array => [
                'id' => $installment->id,
                'sequence' => $installment->sequence,
                'due_on' => $installment->due_on?->toDateString(),
                'amount' => $installment->amount,
                'paid_amount' => $installment->paid_amount,
                'remaining' => $installment->remaining(),
                'status' => $installment->status,
            ])
            ->values()
            ->all();
    }
}
