<?php

namespace App\Actions\Deposits;

use App\Data\Deposits\DecideDepositRefundData;
use App\Enums\DepositRefundStatus;
use App\Models\DepositRefund;
use App\Models\Organization;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Service;

/**
 * Approves or rejects a pending deposit refund.
 *
 * The state guard lives here rather than in the controller: only `Pending`
 * may move, so paid and rejected rows can never be re-decided.
 * `UpdateDepositRefundRequest` surfaces the same rule to the user as a
 * field error; this is the enforcement.
 *
 * Big net payouts need two distinct approvers: the first approval is
 * banked on the record while it stays pending, and only a different
 * person releases it. Small refunds keep the single-approval path, and
 * rejections always stay single-handed. The tenant is notified of the
 * final outcome only.
 */
class DecideDepositRefund extends Service
{
    public function __construct(private NotificationService $notifications) {}

    public function handle(DepositRefund $refund, User $decider, DecideDepositRefundData $data, bool $notify = true): DepositRefund
    {
        // Idempotent for closed refunds: a retry or double-click after a
        // decision lands back on the same record, not a second payout.
        // Inspection states still abort — they must pass review first.
        if ($refund->status->isDecided()) {
            return $refund;
        }

        abort_unless($refund->status === DepositRefundStatus::Pending, 422, 'Only a pending refund can be decided.');

        if (! $data->approve) {
            return $this->transaction(function () use ($refund, $decider, $data, $notify): DepositRefund {
                $refund->forceFill([
                    'status' => DepositRefundStatus::Rejected,
                    'decided_by' => $decider->id,
                    'decided_at' => now(),
                    'decision_note' => $data->note,
                ]);
                $this->save($refund);

                if ($notify) {
                    $locale = $this->notifications->localeForRefund($refund);
                    $note = $data->note !== null && $data->note !== ''
                        ? __('simple.tenant.note_from_landlord', ['note' => $data->note], $locale)
                        : '';

                    $this->notifications->notifyTenantForRefund(
                        $refund,
                        __('simple.tenant.deposit_rejected_subject', [], $locale),
                        __('simple.tenant.deposit_rejected_body', [
                            'currency' => $refund->currency,
                            'amount' => $refund->amount(),
                            'note' => $note,
                        ], $locale),
                    );
                }

                return $refund->refresh();
            });
        }

        if ($this->isOverThreshold($refund) && $refund->approved_by === null) {
            return $this->transaction(function () use ($refund, $decider): DepositRefund {
                $refund->forceFill([
                    'approved_by' => $decider->id,
                    'approved_at' => now(),
                ]);
                $this->save($refund);

                return $refund->refresh();
            });
        }

        abort_if(
            $refund->approved_by !== null && (int) $refund->approved_by === (int) $decider->id && $this->isOverThreshold($refund),
            422,
            'A second, different approver is required for this payout.'
        );

        return $this->transaction(function () use ($refund, $decider, $data, $notify): DepositRefund {
            $refund->forceFill([
                'status' => DepositRefundStatus::Approved,
                'decided_by' => $decider->id,
                'decided_at' => now(),
                'decision_note' => $data->note,
            ]);
            $this->save($refund);

            if ($notify) {
                $locale = $this->notifications->localeForRefund($refund);
                $note = $data->note !== null && $data->note !== ''
                    ? __('simple.tenant.note_from_landlord', ['note' => $data->note], $locale)
                    : '';

                $this->notifications->notifyTenantForRefund(
                    $refund,
                    __('simple.tenant.deposit_approved_subject', [], $locale),
                    __('simple.tenant.deposit_approved_body', [
                        'currency' => $refund->currency,
                        'amount' => $refund->amount(),
                        'note' => $note,
                    ], $locale),
                );
            }

            return $refund->refresh();
        });
    }

    /**
     * Whether the net payout (refund minus deductions) exceeds the
     * organization's two-person threshold. No threshold means single
     * approval, as before.
     */
    private function isOverThreshold(DepositRefund $refund): bool
    {
        $organization = Organization::query()->whereKey($refund->organization_id)->first(['settings']);

        $threshold = $organization?->depositApprovalThreshold();

        if ($threshold === null) {
            return false;
        }

        return bccomp($refund->netPayout(), $threshold, 2) === 1;
    }
}
