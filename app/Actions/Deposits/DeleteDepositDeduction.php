<?php

declare(strict_types=1);

namespace App\Actions\Deposits;

use App\Enums\DepositRefundStatus;
use App\Models\DepositDeduction;
use App\Models\DepositRefund;
use App\Models\Organization;
use App\Models\User;
use App\Services\Service;

/**
 * Removes a damage line item. Formal-flow refunds lock once submitted;
 * simple-flow pending refunds stay editable until they settle.
 */
class DeleteDepositDeduction extends Service
{
    public function handle(DepositRefund $refund, DepositDeduction $deduction, User $actor): void
    {
        abort_unless($deduction->refund_id === $refund->id, 404);

        $organization = Organization::query()->whereKey($refund->organization_id)->first(['settings']);
        $simplePending = $refund->status === DepositRefundStatus::Pending
            && $organization !== null
            && ! $organization->formalRefundFlow();

        abort_unless(
            $refund->status === DepositRefundStatus::AwaitingInspection || $simplePending,
            422,
            'Submitted deductions can no longer be removed.'
        );

        $this->transaction(function () use ($deduction): void {
            $deduction->clearMediaCollection('photos');
            $this->delete($deduction);
        });
    }
}
