<?php

declare(strict_types=1);

namespace App\Actions\Handovers;

use App\Models\CashHandover;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Service;
use Carbon\CarbonImmutable;

/**
 * Close a caretaker's day: recount what the system recorded for them,
 * compare it with the cash they physically counted, and tell the owners.
 */
class SubmitCashHandover extends Service
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, Organization $organization, array $data): CashHandover
    {
        $date = CarbonImmutable::today();
        $currency = (string) ($organization->settings['currency'] ?? 'KES');

        $payments = Payment::query()
            ->where('organization_id', $organization->id)
            ->where('created_by', $actor->id)
            ->where('status', 'received')
            ->whereDate('paid_on', $date->toDateString())
            ->get(['amount', 'method']);

        $recorded = '0.00';
        $cash = '0.00';

        foreach ($payments as $payment) {
            $amount = number_format((float) $payment->amount, 2, '.', '');
            $recorded = bcadd($recorded, $amount, 2);

            if ($payment->method === 'cash') {
                $cash = bcadd($cash, $amount, 2);
            }
        }

        $offlineCash = number_format((float) ($data['offline_cash_total'] ?? 0), 2, '.', '');
        $offlineRecorded = number_format((float) ($data['offline_recorded_total'] ?? 0), 2, '.', '');
        $offlineCount = (int) ($data['offline_payment_count'] ?? 0);
        $offlineUuids = array_values(array_unique($data['offline_client_uuids'] ?? []));

        $cash = bcadd($cash, $offlineCash, 2);
        $recorded = bcadd($recorded, $offlineRecorded, 2);
        $count = $payments->count() + $offlineCount;

        $counted = number_format((float) $data['counted_total'], 2, '.', '');
        $discrepancy = bcsub($counted, $cash, 2);

        $handover = $this->transaction(function () use ($actor, $organization, $date, $recorded, $cash, $counted, $discrepancy, $data, $offlineCash, $offlineRecorded, $offlineCount, $offlineUuids, $count): CashHandover {
            $handover = CashHandover::query()->firstOrNew([
                'organization_id' => $organization->id,
                'user_id' => $actor->id,
                'handover_date' => $date->toDateString(),
            ]);

            $handover->fill([
                'expected_total' => $cash,
                'recorded_total' => $recorded,
                'offline_cash_total' => $offlineCash,
                'offline_recorded_total' => $offlineRecorded,
                'offline_client_uuids' => $offlineUuids,
                'counted_total' => $counted,
                'discrepancy' => $discrepancy,
                'payment_count' => $count,
                'offline_payment_count' => $offlineCount,
                'note' => $data['note'] ?? null,
                'status' => CashHandover::STATUS_SUBMITTED,
                'acknowledged_by' => null,
                'acknowledged_at' => null,
            ]);

            return $this->save($handover);
        });

        app(NotificationService::class)->notifyOwnersFor(
            $organization,
            fn (string $locale): array => [
                __('simple.tenant.handover_subject', ['name' => $actor->name], $locale),
                $this->message($actor, $date, $currency, $recorded, $cash, $counted, $discrepancy, $count, $offlineCount, $offlineCash, $data['note'] ?? null, $locale),
            ],
            route('tenant.payments.index'),
        );

        return $handover;
    }

    private function message(
        User $actor,
        CarbonImmutable $date,
        string $currency,
        string $recorded,
        string $cash,
        string $counted,
        string $discrepancy,
        int $count,
        int $offlineCount,
        string $offlineCash,
        ?string $note,
        string $locale,
    ): string {
        $difference = bccomp($discrepancy, '0', 2) === 0
            ? __('simple.tenant.handover_difference_matches', [], $locale)
            : (bccomp($discrepancy, '0', 2) === 1
                ? __('simple.tenant.handover_difference_over', [
                    'amount' => number_format((float) abs((float) $discrepancy), 2),
                    'currency' => $currency,
                ], $locale)
                : __('simple.tenant.handover_difference_short', [
                    'amount' => number_format((float) abs((float) $discrepancy), 2),
                    'currency' => $currency,
                ], $locale));

        $body = __('simple.tenant.handover_body', [
            'name' => $actor->name,
            'date' => $date->format('j F Y'),
            'currency' => $currency,
            'recorded' => $recorded,
            'count' => $count,
            'payments' => $count === 1
                ? __('simple.common.payment_one', [], $locale)
                : __('simple.common.payment_many', [], $locale),
            'cash' => $cash,
            'counted' => $counted,
            'difference' => $difference,
        ], $locale);

        if ($offlineCount > 0) {
            $body .= trans_choice('simple.tenant.handover_offline', $offlineCount, [
                'currency' => $currency,
                'amount' => $offlineCash,
                'count' => $offlineCount,
            ], $locale);
        }

        if (filled($note)) {
            $body .= __('simple.tenant.handover_note', ['note' => $note], $locale);
        }

        return $body;
    }
}
