<?php

declare(strict_types=1);

namespace App\Actions\Deposits;

use App\Actions\Payments\CreatePayment;
use App\Data\Deposits\MarkDepositRefundPaidData;
use App\Enums\DepositRefundStatus;
use App\Models\DepositRefund;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Service;

/**
 * Marks an approved refund as paid. Only `approved` moves: paying a
 * pending refund would skip the decision, and re-paying a paid one
 * would double-count the payout. The payout is also written to the
 * payments trail (type other, status refunded) so the money never
 * leaves the books silently — refunded rows never reduce arrears.
 */
class MarkDepositRefundPaid extends Service
{
    public function __construct(
        private NotificationService $notifications,
        private CreatePayment $createPayment,
    ) {}

    public function handle(DepositRefund $refund, User $payer, MarkDepositRefundPaidData $data): DepositRefund
    {
        abort_unless($refund->status === DepositRefundStatus::Approved, 422, 'Only an approved refund can be marked paid.');

        return $this->transaction(function () use ($refund, $payer, $data): DepositRefund {
            $refund->forceFill([
                'status' => DepositRefundStatus::Paid,
                'paid_by' => $payer->id,
                'paid_at' => now(),
                'paid_reference' => $data->reference,
            ]);
            $this->save($refund);

            $this->createPayment->handle($payer, (int) $refund->organization_id, [
                'lease_id' => $refund->lease_id,
                // amount() renders a thousands separator for display; the
                // payout row needs a plain decimal string.
                'amount' => number_format($refund->amount_cents / 100, 2, '.', ''),
                'currency' => $refund->currency,
                'paid_on' => today()->toDateString(),
                'method' => 'other',
                'reference' => $data->reference,
                'status' => 'refunded',
                'type' => 'other',
                'notes' => 'Deposit refund payout.',
                'deposit_refund_id' => $refund->id,
            ]);

            $this->notifications->notifyTenantForRefund(
                $refund,
                "Deposit refund paid ({$refund->currency} {$refund->amount()})",
                "Your deposit refund of {$refund->currency} {$refund->amount()} has been paid."
                .($data->reference !== null ? " Reference: {$data->reference}." : ''),
            );

            return $refund->refresh();
        });
    }
}
