<?php

declare(strict_types=1);

namespace App\Actions\Leases;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\User;
use App\Services\Service;

/**
 * Fixed monthly or one-time extras for the units a Simple owner picks.
 * Only active tenancies are billable; a vacant unit is skipped rather
 * than charged to nobody.
 */
class AddSimpleCharges extends Service
{
    /**
     * @param  list<int>  $unitIds
     * @param  array<string, mixed>  $data
     * @return array{created: int, skipped: int}
     */
    public function handle(User $actor, Organization $organization, array $unitIds, array $data): array
    {
        $kind = (string) ($data['kind'] ?? '');
        abort_if($kind === 'metered' && count($unitIds) !== 1, 422, 'A meter reading applies to one unit at a time.');

        $amount = (string) ($data['amount'] ?? '0.00');
        $meta = null;

        if ($kind === 'metered') {
            $previous = (string) ($data['previous_reading'] ?? '0');
            $current = (string) ($data['current_reading'] ?? '0');
            $rate = (string) ($data['rate'] ?? '0');
            $amount = bcmul(bcsub($current, $previous, 2), $rate, 2);
            $meta = [
                'previous_reading' => $previous,
                'current_reading' => $current,
                'rate' => $rate,
            ];

            abort_if(bccomp($amount, '0', 2) !== 1, 422, 'The meter reading has no billable consumption.');
        }

        $storedKind = $kind === 'metered' ? 'one_time' : $kind;

        $leases = Lease::query()
            ->where('organization_id', $organization->id)
            ->whereIn('unit_id', $unitIds)
            ->where('status', 'active')
            ->whereNull('ends_at')
            ->get();

        if ($leases->isEmpty()) {
            return ['created' => 0, 'skipped' => count($unitIds)];
        }

        return $this->transaction(function () use ($actor, $organization, $leases, $data, $unitIds, $storedKind, $amount, $meta): array {
            $created = 0;

            foreach ($leases as $lease) {
                app(CreateLeaseAdditionalCharge::class)->handle($actor, $organization, $lease, [
                    'name' => $data['name'],
                    'kind' => $storedKind,
                    'amount' => $amount,
                    'meta' => $meta,
                    'currency' => $data['currency'] ?? $lease->currency ?? 'KES',
                ]);
                $created++;
            }

            return [
                'created' => $created,
                'skipped' => max(0, count($unitIds) - $created),
            ];
        });
    }
}
