<?php

declare(strict_types=1);

namespace App\Actions\PaymentPlans;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\PaymentPlan;
use App\Models\PaymentPlanInstallment;
use App\Models\User;
use App\Services\RentArrearsService;
use App\Services\Service;
use Carbon\CarbonImmutable;

/**
 * Split a lease's current outstanding balance into a fixed monthly plan.
 * The plan is a payment view; RentArrearsService remains the source of
 * truth for what is still owed.
 */
class CreatePaymentPlan extends Service
{
    public function __construct(private RentArrearsService $arrears) {}

    public function handle(
        User $actor,
        Organization $organization,
        Lease $lease,
        int $installments,
        string $startsOn,
        ?string $note = null,
    ): PaymentPlan {
        abort_unless($lease->organization_id === $organization->id, 404);
        abort_unless($lease->isActive(), 422, 'Only an active lease can have a payment plan.');
        abort_if($installments < 2 || $installments > 36, 422, 'Choose between 2 and 36 instalments.');

        abort_if(
            PaymentPlan::query()
                ->where('lease_id', $lease->id)
                ->where('status', PaymentPlan::STATUS_ACTIVE)
                ->exists(),
            422,
            'This lease already has an active payment plan.',
        );

        $balance = $this->arrears->balanceFor($lease);
        $total = number_format((float) $balance['outstanding'], 2, '.', '');

        abort_unless(bccomp($total, '0', 2) === 1, 422, 'There is nothing outstanding to plan.');

        return $this->transaction(function () use ($actor, $organization, $lease, $installments, $startsOn, $note, $total): PaymentPlan {
            $start = CarbonImmutable::parse($startsOn);

            $plan = $this->save(new PaymentPlan([
                'organization_id' => $organization->id,
                'lease_id' => $lease->id,
                'created_by' => $actor->id,
                'total_amount' => $total,
                'currency' => $lease->currency ?? 'KES',
                'installments_count' => $installments,
                'starts_on' => $start->toDateString(),
                'status' => PaymentPlan::STATUS_ACTIVE,
                'note' => $note,
            ]));

            $base = bcdiv($total, (string) $installments, 2);
            // Spread the rounding cents over the first instalments so the
            // schedule sums exactly to the total and no one row looks odd.
            $remainderCents = (int) round(
                (float) bcsub($total, bcmul($base, (string) $installments, 2), 2) * 100,
            );

            for ($index = 1; $index <= $installments; $index++) {
                $amount = $index <= $remainderCents
                    ? bcadd($base, '0.01', 2)
                    : $base;

                $this->save(new PaymentPlanInstallment([
                    'payment_plan_id' => $plan->id,
                    'sequence' => $index,
                    'due_on' => $start->addMonthsNoOverflow($index - 1)->toDateString(),
                    'amount' => $amount,
                    'paid_amount' => '0.00',
                    'status' => PaymentPlanInstallment::STATUS_PENDING,
                ]));
            }

            return $plan->refresh()->load('installments');
        });
    }
}
