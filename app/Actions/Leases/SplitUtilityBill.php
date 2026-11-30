<?php

namespace App\Actions\Leases;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use App\Services\Service;
use App\Support\UtilityBilling;
use Illuminate\Support\Collection;

/**
 * Posts one bill across a property's occupied leases — the water bill
 * split equally, or a fixed amount per occupied lease. Occupied means an
 * active lease: vacant units bill nobody, and the result reports how many
 * were skipped so the vacancy never passes silently. Foreign-currency
 * leases are skipped and counted, never converted behind the landlord's
 * back.
 *
 * Shares use largest-remainder math so the posted lines tie to the bill
 * total to the cent.
 *
 * @param  array<string, mixed>  $data
 * @return array{created: int, per_lease: list<array{lease_id: int, amount: string}>, vacant_units: int, skipped_currency: int}
 */
class SplitUtilityBill extends Service
{
    public function handle(User $actor, Organization $organization, Property $property, array $data): array
    {
        $mode = (string) ($data['mode'] ?? 'equal');
        abort_unless(in_array($mode, ['equal', 'fixed'], true), 422, 'Unknown split mode.');

        $currency = strtoupper((string) ($data['currency'] ?? 'KES'));

        if ($mode === 'equal') {
            $amounts = $this->equalShares(
                number_format((float) ($data['total'] ?? 0), 2, '.', ''),
                $leases = $this->occupiedLeases($organization, $property)
            );
        } else {
            $perLease = number_format((float) ($data['amount'] ?? 0), 2, '.', '');
            abort_unless(bccomp($perLease, '0', 2) === 1, 422, 'A bill needs an amount above zero.');
            $leases = $this->occupiedLeases($organization, $property);
            abort_if($leases->isEmpty(), 422, 'No occupied leases to bill.');
            $amounts = $leases
                ->mapWithKeys(fn (Lease $lease): array => [$lease->id => $perLease])
                ->all();
        }

        $vacantUnits = $property->units()
            ->whereNotIn('id', $leases->map(fn (Lease $lease) => $lease->unit_id)->filter()->all())
            ->count();

        return $this->transaction(function () use ($actor, $organization, $data, $currency, $amounts, $vacantUnits): array {
            $created = 0;
            $skippedCurrency = 0;
            $perLease = [];

            foreach (array_keys($amounts) as $leaseId) {
                $lease = Lease::query()->whereKey($leaseId)->firstOrFail();

                if (strtoupper((string) ($lease->currency ?? 'KES')) !== $currency) {
                    $skippedCurrency++;

                    continue;
                }

                $lease->additionalCharges()->create([
                    'organization_id' => $organization->id,
                    'name' => $data['name'],
                    'kind' => 'one_time',
                    'amount' => $amounts[$leaseId],
                    'currency' => $currency,
                    'gl_code' => $data['gl_code'] ?? null,
                    'is_active' => true,
                    'created_by' => $actor->id,
                ]);
                $created++;
                $perLease[] = ['lease_id' => $leaseId, 'amount' => $amounts[$leaseId]];
            }

            return [
                'created' => $created,
                'per_lease' => $perLease,
                'vacant_units' => $vacantUnits,
                'skipped_currency' => $skippedCurrency,
            ];
        });
    }

    /**
     * @return Collection<int, Lease>
     */
    private function occupiedLeases(Organization $organization, Property $property): Collection
    {
        return Lease::query()
            ->where('organization_id', $organization->id)
            ->where('property_id', $property->id)
            ->active()
            ->get();
    }

    /**
     * @param  Collection<int, Lease>  $leases
     * @return array<int, string> lease id => amount
     */
    private function equalShares(string $total, Collection $leases): array
    {
        abort_unless(bccomp($total, '0', 2) === 1, 422, 'A bill needs an amount above zero.');
        abort_if($leases->isEmpty(), 422, 'No occupied leases to bill.');

        return UtilityBilling::sharedShares(
            $total,
            $leases->mapWithKeys(fn (Lease $lease): array => [$lease->id => 1])->all()
        );
    }
}
