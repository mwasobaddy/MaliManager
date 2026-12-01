<?php

namespace App\Actions\Deposits;

use App\Data\Deposits\DecideDepositRefundData;
use App\Data\Deposits\MarkDepositRefundPaidData;
use App\Enums\DepositRefundStatus;
use App\Models\DepositRefund;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Service;

/**
 * The simple-flow settlement: approve and pay a pending refund in one
 * step with a single tenant notification. Only pending refunds qualify —
 * anything already moving through the formal flow keeps its own path —
 * and big payouts still need two people: one click cannot overrule the
 * threshold, so an over-threshold refund 422s instead of paying.
 */
class ApproveAndPayRefund extends Service
{
    public function __construct(
        private NotificationService $notifications,
        private DecideDepositRefund $decide,
        private MarkDepositRefundPaid $markPaid,
    ) {}

    public function handle(DepositRefund $refund, User $actor, MarkDepositRefundPaidData $paid): DepositRefund
    {
        abort_unless($refund->status === DepositRefundStatus::Pending, 422, 'Only a pending refund can be settled in one step.');

        return $this->transaction(function () use ($refund, $actor, $paid): DepositRefund {
            $decided = $this->decide->handle(
                $refund,
                $actor,
                new DecideDepositRefundData(approve: true, note: null),
                notify: false,
            );

            abort_unless($decided->status === DepositRefundStatus::Approved, 422, 'This payout needs a second, different approver first.');

            return $this->markPaid->handle($decided->fresh(), $actor, $paid);
        });
    }
}
