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
        $leases = Lease::query()
            ->where('organization_id', $organization->id)
            ->whereIn('unit_id', $unitIds)
            ->where('status', 'active')
            ->whereNull('ends_at')
            ->get();

        if ($leases->isEmpty()) {
            return ['created' => 0, 'skipped' => count($unitIds)];
        }

        return $this->transaction(function () use ($actor, $organization, $leases, $data, $unitIds): array {
            $created = 0;

            foreach ($leases as $lease) {
                app(CreateLeaseAdditionalCharge::class)->handle($actor, $organization, $lease, [
                    'name' => $data['name'],
                    'kind' => $data['kind'],
                    'amount' => $data['amount'],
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
