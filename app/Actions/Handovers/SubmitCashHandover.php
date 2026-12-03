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

        $counted = number_format((float) $data['counted_total'], 2, '.', '');
        $discrepancy = bcsub($counted, $cash, 2);

        $handover = $this->transaction(function () use ($actor, $organization, $date, $recorded, $cash, $counted, $discrepancy, $payments, $data): CashHandover {
            $handover = CashHandover::query()->firstOrNew([
                'organization_id' => $organization->id,
                'user_id' => $actor->id,
                'handover_date' => $date->toDateString(),
            ]);

            $handover->fill([
                'expected_total' => $cash,
                'recorded_total' => $recorded,
                'counted_total' => $counted,
                'discrepancy' => $discrepancy,
                'payment_count' => $payments->count(),
                'note' => $data['note'] ?? null,
                'status' => CashHandover::STATUS_SUBMITTED,
                'acknowledged_by' => null,
                'acknowledged_at' => null,
            ]);

            return $this->save($handover);
        });

        app(NotificationService::class)->notifyOwners(
            $organization,
            'Cash handover from '.$actor->name,
            $this->message($actor, $date, $currency, $recorded, $cash, $counted, $discrepancy, $payments->count(), $data['note'] ?? null),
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
        ?string $note,
    ): string {
        $difference = bccomp($discrepancy, '0', 2) === 0
            ? 'matches the expected cash'
            : (bccomp($discrepancy, '0', 2) === 1
                ? 'is over by '.number_format((float) abs((float) $discrepancy), 2).' '.$currency
                : 'is short by '.number_format((float) abs((float) $discrepancy), 2).' '.$currency);

        $body = sprintf(
            '%s closed %s. Recorded %s %s across %d payment%s; cash was %s %s. Counted %s %s, which %s.',
            $actor->name,
            $date->format('j F Y'),
            $currency,
            $recorded,
            $count,
            $count === 1 ? '' : 's',
            $currency,
            $cash,
            $currency,
            $counted,
            $difference,
        );

        if (filled($note)) {
            $body .= ' Note: '.$note;
        }

        return $body;
    }
}
