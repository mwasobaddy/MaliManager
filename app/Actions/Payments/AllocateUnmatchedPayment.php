<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Services\Service;
use App\Services\StatementPeriodService;

/**
 * Attach a suspense M-Pesa payment to the lease that paid it. The money
 * was already received by Safaricom; allocating it only names the tenant
 * and lets it reduce that lease's balance.
 */
class AllocateUnmatchedPayment extends Service
{
    public function __construct(private StatementPeriodService $periods) {}

    public function handle(Payment $payment, Organization $organization, int $leaseId, User $actor): Payment
    {
        abort_unless($payment->organization_id === $organization->id, 404);
        $this->periods->assertDateIsOpen($payment->organization_id, $payment->paid_on?->toDateString());
        abort_unless(
            $payment->lease_id === null && $payment->mpesa_receipt !== null,
            422,
            'That payment is already allocated or is not an M-Pesa receipt.',
        );

        $lease = Lease::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->find($leaseId);

        abort_if($lease === null, 422, 'Pick an active tenancy in this organization.');

        $payment->fill([
            'lease_id' => $lease->id,
            'occupant_id' => $lease->occupant_id,
            'tenant_id' => $lease->tenant_id ?? $payment->tenant_id,
            'status' => 'received',
            'type' => $payment->type ?: 'rent',
        ]);

        return $this->save($payment);
    }
}
