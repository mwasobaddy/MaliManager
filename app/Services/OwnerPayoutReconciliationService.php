<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Organization;
use App\Models\OwnerPayout;
use App\Models\Property;
use Illuminate\Support\Collection;

/**
 * Distribution vs recorded payout for a month, by property and currency.
 * Variance is the unpaid (or overpaid, when negative) distribution.
 */
class OwnerPayoutReconciliationService extends Service
{
    public function __construct(private OwnerStatementService $statements) {}

    /**
     * @param  array<int>  $propertyIds
     * @return array{rows: list<array<string, string|int>>, totals: array<string, array<string, string>>}
     */
    public function forOrganization(Organization $organization, int $year, int $month, array $propertyIds): array
    {
        $properties = Property::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', $propertyIds)
            ->orderBy('name')
            ->get(['id', 'name', 'address', 'city', 'settings', 'organization_id']);

        $payouts = OwnerPayout::query()
            ->where('organization_id', $organization->id)
            ->where('year', $year)
            ->where('month', $month)
            ->get()
            ->groupBy(fn (OwnerPayout $payout): string => $payout->property_id.'|'.strtoupper($payout->currency));

        $rows = [];
        $totals = [];

        foreach ($properties as $property) {
            $statement = $this->statements->forProperty($organization, $property, $year, $month);

            foreach ($statement['sections'] as $section) {
                $currency = strtoupper((string) $section['currency']);
                $distribution = (string) ($section['distribution'] ?? '0.00');
                $group = $payouts->get($property->id.'|'.$currency, collect());
                $paid = $this->sumByStatus($group, OwnerPayout::STATUS_PAID);
                $pending = $this->sumByStatus($group, OwnerPayout::STATUS_PENDING);
                $variance = bcsub($distribution, $paid, 2);

                $rows[] = [
                    'property_id' => $property->id,
                    'property' => $property->name,
                    'currency' => $currency,
                    'distribution' => $distribution,
                    'paid' => $paid,
                    'pending' => $pending,
                    'variance' => $variance,
                    'payouts' => $group->count(),
                    'status' => bccomp($variance, '0', 2) === 0 ? 'settled' : (bccomp($variance, '0', 2) === 1 ? 'unpaid' : 'overpaid'),
                ];

                $totals[$currency] ??= ['distribution' => '0.00', 'paid' => '0.00', 'pending' => '0.00', 'variance' => '0.00'];
                $totals[$currency]['distribution'] = bcadd($totals[$currency]['distribution'], $distribution, 2);
                $totals[$currency]['paid'] = bcadd($totals[$currency]['paid'], $paid, 2);
                $totals[$currency]['pending'] = bcadd($totals[$currency]['pending'], $pending, 2);
                $totals[$currency]['variance'] = bcadd($totals[$currency]['variance'], $variance, 2);
            }
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * @param  Collection<int, OwnerPayout>  $payouts
     */
    private function sumByStatus(Collection $payouts, string $status): string
    {
        $total = '0.00';

        foreach ($payouts->where('status', $status) as $payout) {
            $total = bcadd($total, (string) $payout->amount, 2);
        }

        return $total;
    }
}
