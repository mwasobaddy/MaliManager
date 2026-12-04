<?php

declare(strict_types=1);

namespace App\Actions\Charges;

use App\Models\MeterReading;
use App\Services\Service;

/**
 * Recalculate every reading after a correction or deletion so later rows
 * inherit the right previous value and their charges follow.
 */
class RecomputeMeterReadingChain extends Service
{
    public function handle(int $leaseId, string $name): void
    {
        $this->transaction(function () use ($leaseId, $name): void {
            $readings = MeterReading::query()
                ->where('lease_id', $leaseId)
                ->where('name', $name)
                ->orderBy('read_on')
                ->orderBy('id')
                ->get();

            $previous = '0.00';

            foreach ($readings as $reading) {
                if ($reading->is_reset) {
                    $previous = '0.00';
                }

                $consumption = bcsub((string) $reading->current_reading, $previous, 2);

                abort_if(bccomp($consumption, '0', 2) === -1, 422, 'A corrected reading leaves a later reading below its previous value.');

                $amount = bcmul($consumption, (string) $reading->rate, 2);

                $reading->fill([
                    'previous_reading' => $previous,
                    'consumption' => $consumption,
                    'amount' => $amount,
                ]);
                $this->save($reading);

                $charge = $reading->charge;

                if ($charge !== null) {
                    $charge->fill([
                        'amount' => $amount,
                        'meta' => [
                            'previous_reading' => $previous,
                            'current_reading' => (string) $reading->current_reading,
                            'rate' => (string) $reading->rate,
                            'is_reset' => $reading->is_reset,
                        ],
                    ]);
                    $this->save($charge);
                }

                $previous = (string) $reading->current_reading;
            }
        });
    }
}
