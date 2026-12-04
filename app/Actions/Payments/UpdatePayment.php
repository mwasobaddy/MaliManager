<?php

namespace App\Actions\Payments;

use App\Actions\PaymentPlans\RecomputePaymentPlan;
use App\Actions\Payments\Concerns\PaymentHelpers;
use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Services\PaymentService;
use App\Services\Service;
use App\Services\StatementPeriodService;

class UpdatePayment extends Service
{
    use PaymentHelpers;

    public function __construct(private StatementPeriodService $periods) {}

    public function handle(Payment $payment, array $data): Payment
    {
        $this->periods->assertDateIsOpen($payment->organization_id, $payment->paid_on?->toDateString());
        $this->periods->assertDateIsOpen($payment->organization_id, $data['paid_on'] ?? null);

        $previousLeaseId = $payment->lease_id;

        $updated = $this->transaction(function () use ($payment, $data) {
            $lease = app(PaymentService::class)->resolveLease($data + ['organization_id' => $payment->organization_id]);

            $payment->fill([
                'lease_id' => $lease->id,
                'occupant_id' => $lease->occupant_id,
                'amount' => $data['amount'],
                'currency' => $data['currency'] ?? $payment->currency,
                'paid_on' => $data['paid_on'],
                'period_start' => $data['period_start'] ?? null,
                'period_end' => $data['period_end'] ?? null,
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'status' => $data['status'] ?? $payment->status,
                'notes' => $data['notes'] ?? null,
            ]);

            return $this->save($payment);
        });

        foreach (array_unique(array_filter([$previousLeaseId, $updated->lease_id])) as $leaseId) {
            PaymentPlan::query()
                ->where('lease_id', $leaseId)
                ->whereIn('status', [PaymentPlan::STATUS_ACTIVE, PaymentPlan::STATUS_COMPLETED])
                ->get()
                ->each(fn (PaymentPlan $plan) => app(RecomputePaymentPlan::class)->handle($plan));
        }

        return $updated;
    }
}
