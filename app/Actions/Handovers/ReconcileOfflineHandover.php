<?php

declare(strict_types=1);

namespace App\Actions\Handovers;

use App\Models\CashHandover;
use App\Models\Payment;
use App\Services\Service;
use Carbon\CarbonImmutable;

/**
 * A payment included in a closed day may reach the server later. Move it
 * from that handover's offline bucket into the server totals without
 * changing expected, recorded or counted: those already included it.
 */
class ReconcileOfflineHandover extends Service
{
    public function handle(Payment $payment): void
    {
        if ($payment->recorded_offline_at === null || $payment->client_uuid === null) {
            return;
        }

        $handover = CashHandover::query()
            ->where('organization_id', $payment->organization_id)
            ->where('user_id', $payment->created_by)
            ->whereDate('handover_date', CarbonImmutable::parse($payment->paid_on)->toDateString())
            ->first();

        if ($handover === null) {
            return;
        }

        $included = $handover->offline_client_uuids ?? [];

        if (! in_array($payment->client_uuid, $included, true)) {
            return;
        }

        $included = array_values(array_diff($included, [$payment->client_uuid]));
        $amount = number_format((float) $payment->amount, 2, '.', '');

        $offlineCash = $payment->method === 'cash'
            ? bcsub($handover->offline_cash_total, $amount, 2)
            : $handover->offline_cash_total;

        $handover->fill([
            'offline_client_uuids' => $included,
            'offline_cash_total' => bccomp($offlineCash, '0', 2) === -1 ? '0.00' : $offlineCash,
            'offline_recorded_total' => bccomp(bcsub($handover->offline_recorded_total, $amount, 2), '0', 2) === -1
                ? '0.00'
                : bcsub($handover->offline_recorded_total, $amount, 2),
            'offline_payment_count' => max(0, $handover->offline_payment_count - 1),
        ]);

        $this->save($handover);
    }
}
