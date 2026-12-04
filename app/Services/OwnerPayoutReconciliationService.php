<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\OwnerPayout;
use App\Models\Property;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Distribution vs recorded payout for a month, by property and currency.
 * Variance is the unpaid (or overpaid, when negative) distribution.
 */
class OwnerPayoutReconciliationService extends Service
{
    public function __construct(
        private OwnerStatementService $statements,
        private RentArrearsService $arrears,
    ) {}

    /**
     * @param  array<int>  $propertyIds
     * @return array{rows: list<array<string, string|int>>, totals: array<string, array<string, string>>, ageing: list<array{bucket: string, currency: string, variance: string}>}
     */
    public function forOrganization(
        Organization $organization,
        int $year,
        int $month,
        array $propertyIds,
        ?int $propertyId = null,
        ?string $currency = null,
    ): array {
        $properties = Property::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', $propertyIds)
            ->when($propertyId !== null, fn ($query) => $query->whereKey($propertyId))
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
        $ageing = [];

        foreach ($properties as $property) {
            $statement = $this->statements->forProperty($organization, $property, $year, $month);

            foreach ($statement['sections'] as $section) {
                $sectionCurrency = strtoupper((string) $section['currency']);

                if ($currency !== null && $sectionCurrency !== strtoupper($currency)) {
                    continue;
                }

                $distribution = (string) ($section['distribution'] ?? '0.00');
                $group = $payouts->get($property->id.'|'.$sectionCurrency, collect());
                $paid = $this->sumByStatus($group, OwnerPayout::STATUS_PAID);
                $pending = $this->sumByStatus($group, OwnerPayout::STATUS_PENDING);
                $variance = bcsub($distribution, $paid, 2);
                $monthEnd = CarbonImmutable::create($year, max(1, min(12, $month)), 1)->endOfMonth();
                $dueDate = $this->oldestDueDate($property->id, $sectionCurrency);
                $ageFrom = $dueDate ?? $monthEnd;
                $ageDays = bccomp($variance, '0', 2) === 1 ? max(0, (int) $ageFrom->startOfDay()->diffInDays(now()->startOfDay())) : 0;
                $bucket = $ageDays <= 0 ? 'current' : ($ageDays <= 30 ? '30' : ($ageDays <= 60 ? '60' : '90+'));

                $rows[] = [
                    'property_id' => $property->id,
                    'property' => $property->name,
                    'currency' => $sectionCurrency,
                    'distribution' => $distribution,
                    'paid' => $paid,
                    'pending' => $pending,
                    'variance' => $variance,
                    'payouts' => $group->count(),
                    'payout_rows' => $group->map(fn (OwnerPayout $payout): array => [
                        'id' => $payout->id,
                        'amount' => (string) $payout->amount,
                        'status' => $payout->status,
                        'method' => $payout->method,
                        'reference' => $payout->reference,
                        'paid_on' => $payout->paid_on?->toDateString(),
                    ])->values()->all(),
                    'age_days' => $ageDays,
                    'due_date' => $dueDate?->toDateString(),
                    'bucket' => $bucket,
                    'status' => bccomp($variance, '0', 2) === 0 ? 'settled' : (bccomp($variance, '0', 2) === 1 ? 'unpaid' : 'overpaid'),
                ];

                $totals[$sectionCurrency] ??= ['distribution' => '0.00', 'paid' => '0.00', 'pending' => '0.00', 'variance' => '0.00'];
                $totals[$sectionCurrency]['distribution'] = bcadd($totals[$sectionCurrency]['distribution'], $distribution, 2);
                $totals[$sectionCurrency]['paid'] = bcadd($totals[$sectionCurrency]['paid'], $paid, 2);
                $totals[$sectionCurrency]['pending'] = bcadd($totals[$sectionCurrency]['pending'], $pending, 2);
                $totals[$sectionCurrency]['variance'] = bcadd($totals[$sectionCurrency]['variance'], $variance, 2);

                $ageingKey = $bucket.'|'.$sectionCurrency;
                $ageing[$ageingKey] ??= ['bucket' => $bucket, 'currency' => $sectionCurrency, 'variance' => '0.00'];
                $ageing[$ageingKey]['variance'] = bcadd($ageing[$ageingKey]['variance'], $variance, 2);
            }
        }

        return ['rows' => $rows, 'totals' => $totals, 'ageing' => array_values($ageing)];
    }

    private function oldestDueDate(int $propertyId, string $currency): ?CarbonImmutable
    {
        $dates = Lease::query()
            ->where('property_id', $propertyId)
            ->where('status', 'active')
            ->where('currency', $currency)
            ->get()
            ->map(fn (Lease $lease): ?CarbonImmutable => $this->arrears->firstOverdueDate($lease))
            ->filter()
            ->sort()
            ->values();

        return $dates->first();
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
