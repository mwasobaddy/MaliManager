<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Organization;
use App\Models\OwnerStatementDelivery;
use Carbon\CarbonImmutable;

/**
 * What the owner-statement schedulers would queue today, without queueing.
 * Mirrors the command rules: after the last send, capped at 12 months.
 */
class OwnerCatchupPlanner extends Service
{
    /**
     * @return list<array{property_id: int, property: string, months: list<string>}>
     */
    public function propertyPlan(Organization $organization): array
    {
        $period = now()->subMonthNoOverflow()->startOfMonth();
        $floor = $period->copy()->subMonthsNoOverflow(11)->startOfMonth();
        $plan = [];

        foreach ($organization->properties()->orderBy('name')->get(['id', 'name']) as $property) {
            $latest = OwnerStatementDelivery::query()
                ->where('organization_id', $organization->id)
                ->where('property_id', $property->id)
                ->where('kind', 'property')
                ->whereIn('status', [OwnerStatementDelivery::STATUS_QUEUED, OwnerStatementDelivery::STATUS_SENT])
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->first();

            $start = $latest
                ? CarbonImmutable::create($latest->year, $latest->month, 1)->addMonthNoOverflow()
                : $period->copy();

            if ($start->lessThan($floor)) {
                $start = $floor;
            }

            $months = [];

            while ($start->lessThanOrEqualTo($period)) {
                $exists = OwnerStatementDelivery::query()
                    ->where('organization_id', $organization->id)
                    ->where('property_id', $property->id)
                    ->where('kind', 'property')
                    ->where('year', $start->year)
                    ->where('month', $start->month)
                    ->whereIn('status', [OwnerStatementDelivery::STATUS_QUEUED, OwnerStatementDelivery::STATUS_SENT])
                    ->exists();

                if (! $exists) {
                    $months[] = $start->format('Y-m');
                }

                $start = $start->addMonthNoOverflow();
            }

            if ($months !== []) {
                $plan[] = ['property_id' => $property->id, 'property' => $property->name, 'months' => $months];
            }
        }

        return $plan;
    }

    /**
     * @return list<string>
     */
    public function combinedMonths(Organization $organization): array
    {
        $period = now()->subMonthNoOverflow()->startOfMonth();
        $floor = $period->copy()->subMonthsNoOverflow(11)->startOfMonth();
        $latest = OwnerStatementDelivery::query()
            ->where('organization_id', $organization->id)
            ->where('kind', 'combined')
            ->whereIn('status', [OwnerStatementDelivery::STATUS_QUEUED, OwnerStatementDelivery::STATUS_SENT])
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first();

        $start = $latest
            ? CarbonImmutable::create($latest->year, $latest->month, 1)->addMonthNoOverflow()
            : $period->copy();

        if ($start->lessThan($floor)) {
            $start = $floor;
        }

        $months = [];

        while ($start->lessThanOrEqualTo($period)) {
            $exists = OwnerStatementDelivery::query()
                ->where('organization_id', $organization->id)
                ->where('kind', 'combined')
                ->where('year', $start->year)
                ->where('month', $start->month)
                ->whereIn('status', [OwnerStatementDelivery::STATUS_QUEUED, OwnerStatementDelivery::STATUS_SENT])
                ->exists();

            if (! $exists) {
                $months[] = $start->format('Y-m');
            }

            $start = $start->addMonthNoOverflow();
        }

        return $months;
    }
}
