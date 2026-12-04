<?php

declare(strict_types=1);

namespace App\Actions\Charges;

use App\Actions\Leases\CreateLeaseAdditionalCharge;
use App\Models\Lease;
use App\Models\MeterReading;
use App\Models\Organization;
use App\Models\User;
use App\Services\Service;
use App\Services\StaffService;

/**
 * Record one service across many units in a single meter round. Each row
 * creates the usual one-time lease extra plus a reading row that keeps the
 * previous/current/rate trail.
 */
class RecordMeterReadings extends Service
{
    /**
     * @param  array<int, array{lease_id: int, unit_id: int, current_reading: string|float, rate: string|float, is_reset?: bool}>  $rows
     */
    public function handle(
        User $actor,
        Organization $organization,
        string $name,
        string $readOn,
        array $rows,
    ): int {
        abort_if($rows === [], 422, 'Add at least one reading.');

        return $this->transaction(function () use ($actor, $organization, $name, $readOn, $rows): int {
            $created = 0;

            foreach ($rows as $row) {
                $lease = Lease::query()
                    ->where('organization_id', $organization->id)
                    ->where('status', 'active')
                    ->with('unit')
                    ->find($row['lease_id'] ?? 0);

                abort_if($lease === null, 422, 'One of the units no longer has an active tenancy.');
                abort_if((int) $lease->unit_id !== (int) ($row['unit_id'] ?? 0), 422, 'A reading was sent for the wrong unit.');

                if (! $actor->isOwnerOf($organization)) {
                    $allowed = app(StaffService::class)
                        ->delegatedPropertyIds($actor->membershipFor($organization));

                    abort_unless(in_array((int) $lease->property_id, $allowed, true), 404);
                }

                abort_if(
                    MeterReading::query()
                        ->where('lease_id', $lease->id)
                        ->where('name', $name)
                        ->whereDate('read_on', $readOn)
                        ->exists(),
                    422,
                    "A {$name} reading already exists for {$lease->unit?->name} on that date.",
                );

                $isReset = (bool) ($row['is_reset'] ?? false);

                $previous = $isReset
                    ? '0.00'
                    : (MeterReading::query()
                        ->where('lease_id', $lease->id)
                        ->where('name', $name)
                        ->orderByDesc('read_on')
                        ->orderByDesc('id')
                        ->value('current_reading') ?? '0.00');

                $current = number_format((float) $row['current_reading'], 2, '.', '');
                $rate = number_format((float) $row['rate'], 2, '.', '');
                $consumption = bcsub($current, (string) $previous, 2);

                abort_if(
                    bccomp($consumption, '0', 2) !== 1,
                    422,
                    "The current reading for {$lease->unit?->name} must be above the previous reading.",
                );

                $amount = bcmul($consumption, $rate, 2);

                abort_if(bccomp($amount, '0', 2) !== 1, 422, 'A reading produced no billable amount.');

                $charge = app(CreateLeaseAdditionalCharge::class)->handle($actor, $organization, $lease, [
                    'name' => $name,
                    'kind' => 'one_time',
                    'amount' => $amount,
                    'currency' => $lease->currency ?? 'KES',
                    'meta' => [
                        'previous_reading' => (string) $previous,
                        'current_reading' => $current,
                        'rate' => $rate,
                        'is_reset' => $isReset,
                    ],
                ]);

                $this->save(new MeterReading([
                    'organization_id' => $organization->id,
                    'lease_id' => $lease->id,
                    'unit_id' => $lease->unit_id,
                    'lease_additional_charge_id' => $charge->id,
                    'name' => $name,
                    'previous_reading' => (string) $previous,
                    'current_reading' => $current,
                    'is_reset' => $isReset,
                    'consumption' => $consumption,
                    'rate' => $rate,
                    'amount' => $amount,
                    'currency' => $lease->currency ?? 'KES',
                    'read_on' => $readOn,
                    'created_by' => $actor->id,
                ]));

                $created++;
            }

            return $created;
        });
    }
}
