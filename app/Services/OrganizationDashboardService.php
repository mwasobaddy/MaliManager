<?php

namespace App\Services;

use App\Enums\DepositRefundStatus;
use App\Enums\MoveOutNoticeStatus;
use App\Models\Expense;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\MoveOutNotice;
use App\Models\Organization;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Builds the organization-level dashboard payload: aggregate stats plus a
 * per-property comparison for the assets the current user can actually
 * access inside the active tenancy.
 *
 * Owners see every property of the organization; staff only see the
 * properties delegated to them, so every aggregate and series below is
 * scoped to the accessible property IDs.
 */
class OrganizationDashboardService extends Service
{
    /**
     * @return array<string, mixed>
     */
    public function payload(User $user, Organization $organization, ?int $year = null, ?int $month = null): array
    {
        $year ??= (int) date('Y');

        $access = app(PropertyAccessService::class)->organizationsWithProperties($user);
        $propertySummaries = collect(collect($access)->firstWhere('id', $organization->id)['properties'] ?? []);
        $propertyIds = $propertySummaries->pluck('id')->all();

        $properties = collect();
        if ($propertyIds !== []) {
            $properties = Property::query()
                ->whereIn('id', $propertyIds)
                ->with('units:id,property_id,status,rent_amount,rent_frequency')
                ->get(['id', 'name', 'slug', 'city', 'status']);
        }

        $openMaintenanceByProperty = $this->openMaintenanceByProperty($propertyIds);
        $activeLeasesByProperty = $this->activeLeasesByProperty($propertyIds);

        $perProperty = $properties
            ->map(fn (Property $property): array => $this->propertySnapshot(
                $property,
                $openMaintenanceByProperty,
                $activeLeasesByProperty,
            ))
            ->values()
            ->all();

        $overdue = $this->overdueLeases($propertyIds);

        return [
            'organization' => [
                ...$organization->only('id', 'name', 'slug'),
                // Display currency comes from the org's own settings (chosen
                // at signup), not a literal in each page: a USD/UGX org must
                // not render KES figures.
                'currency' => $organization->settings['currency'] ?? 'KES',
            ],
            'available_years' => $this->availableYears($organization, $propertyIds),
            'properties' => $perProperty,
            'properties_count' => count($perProperty),
            'total_units' => (int) array_sum(array_column($perProperty, 'total_units')),
            'occupied' => (int) array_sum(array_column($perProperty, 'occupied')),
            'vacant' => (int) array_sum(array_column($perProperty, 'vacant')),
            'in_maintenance' => (int) array_sum(array_column($perProperty, 'in_maintenance')),
            'open_maintenance' => (int) array_sum(array_column($perProperty, 'open_maintenance')),
            'active_leases' => (int) array_sum(array_column($perProperty, 'active_leases')),
            // Non-owner, active members: the people working the portfolio, as
            // distinct from the occupants who live in it.
            'staff_count' => (int) $organization->users()
                ->wherePivot('is_owner', false)
                ->wherePivot('status', 'active')
                ->count(),
            'rent_potential' => round(array_sum(array_column($perProperty, 'rent_potential')), 2),
            'occupancy_rate' => $this->occupancyRate($perProperty),
            'operations_monthly' => $this->operationsMonthly($organization, $propertyIds, $year, $month),
            'expiring_leases' => $this->expiringLeases($propertyIds),
            'overdue_leases' => $overdue['leases'],
            'overdue_total' => $overdue['total'],
            'overdue_count' => $overdue['count'],
            // The three landlord questions, answered first: who hasn't
            // paid, what's empty, what broke. Scoped like everything else.
            'answers' => $this->landlordAnswers($organization, $propertyIds, $overdue['leases']),
            'flags' => $this->predictiveFlags($organization, $propertyIds),
            'budget_watch' => app(ExpenseService::class)->budgetWatch($organization->id, $propertyIds),
        ];
    }

    /**
     * Per-property comparison snapshot: unit composition, rent potential and
     * the live maintenance/lease counts resolved in bulk by the caller.
     *
     * @param  array<int, int>  $openMaintenanceByProperty
     * @param  array<int, int>  $activeLeasesByProperty
     * @return array<string, mixed>
     */
    private function propertySnapshot(
        Property $property,
        array $openMaintenanceByProperty,
        array $activeLeasesByProperty,
    ): array {
        $units = $property->units;
        $occupied = $units->where('status', 'occupied')->count();
        $totalUnits = $units->count();

        return [
            'id' => $property->id,
            'name' => $property->name,
            'slug' => $property->slug,
            'city' => $property->city,
            'status' => $property->status,
            'total_units' => $totalUnits,
            'occupied' => $occupied,
            'vacant' => $units->where('status', 'vacant')->count(),
            'in_maintenance' => $units->where('status', 'maintenance')->count(),
            'occupancy_rate' => $totalUnits > 0 ? (int) round($occupied / $totalUnits * 100) : 0,
            'rent_potential' => round((float) $units->sum(fn ($unit) => $unit->monthlyEquivalent()), 2),
            'open_maintenance' => (int) ($openMaintenanceByProperty[$property->id] ?? 0),
            'active_leases' => (int) ($activeLeasesByProperty[$property->id] ?? 0),
        ];
    }

    /**
     * @param  array<int, int>  $perProperty
     */
    private function occupancyRate(array $perProperty): int
    {
        $totalUnits = array_sum(array_column($perProperty, 'total_units'));

        if ($totalUnits === 0) {
            return 0;
        }

        return (int) round(array_sum(array_column($perProperty, 'occupied')) / $totalUnits * 100);
    }

    /**
     * @param  list<int>  $propertyIds
     * @return array<int, int>
     */
    private function openMaintenanceByProperty(array $propertyIds): array
    {
        if ($propertyIds === []) {
            return [];
        }

        return MaintenanceRequest::query()
            ->whereIn('property_id', $propertyIds)
            ->whereIn('status', ['opened', 'assigned', 'in_progress'])
            ->select('property_id', DB::raw('count(*) as c'))
            ->groupBy('property_id')
            ->pluck('c', 'property_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * @param  list<int>  $propertyIds
     * @return array<int, int>
     */
    private function activeLeasesByProperty(array $propertyIds): array
    {
        if ($propertyIds === []) {
            return [];
        }

        return Lease::query()
            ->whereIn('property_id', $propertyIds)
            ->where('status', 'active')
            ->select('property_id', DB::raw('count(*) as c'))
            ->groupBy('property_id')
            ->pluck('c', 'property_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * Monthly (or daily when a month is selected) operations series across
     * every accessible property: expense totals, maintenance requests and
     * new leases.
     *
     * @param  list<int>  $propertyIds
     * @return array<int, array<string, float|int|string>>
     */
    private function operationsMonthly(Organization $organization, array $propertyIds, int $year, ?int $month): array
    {
        $labels = $this->axisLabels($year, $month);
        $expenseSeries = [];
        $maintenanceSeries = [];
        $newLeasesSeries = [];

        if ($propertyIds !== []) {
            $expenseQuery = Expense::query()
                ->where('organization_id', $organization->id)
                ->where('expenseable_type', Property::class)
                ->whereIn('expenseable_id', $propertyIds)
                ->whereYear('spent_on', $year);

            if ($month) {
                $expenseQuery->whereMonth('spent_on', $month);
            }

            foreach ($expenseQuery->cursor(['spent_on', 'amount']) as $expense) {
                $key = $this->formatKey($expense->spent_on, $month);
                $expenseSeries[$key] = ($expenseSeries[$key] ?? 0) + (float) $expense->amount;
            }

            $maintenanceQuery = MaintenanceRequest::query()
                ->whereIn('property_id', $propertyIds)
                ->whereYear('created_at', $year);

            if ($month) {
                $maintenanceQuery->whereMonth('created_at', $month);
            }

            foreach ($maintenanceQuery->cursor(['created_at']) as $request) {
                $key = $this->formatKey($request->created_at, $month);
                $maintenanceSeries[$key] = ($maintenanceSeries[$key] ?? 0) + 1;
            }

            $leaseQuery = Lease::query()
                ->whereIn('property_id', $propertyIds)
                ->whereYear('starts_at', $year);

            if ($month) {
                $leaseQuery->whereMonth('starts_at', $month);
            }

            foreach ($leaseQuery->cursor(['starts_at']) as $lease) {
                $key = $this->formatKey($lease->starts_at, $month);
                $newLeasesSeries[$key] = ($newLeasesSeries[$key] ?? 0) + 1;
            }
        }

        return $this->combineAxis($labels, [
            'expenses' => $expenseSeries,
            'maintenance' => $maintenanceSeries,
            'new_leases' => $newLeasesSeries,
        ]);
    }

    /**
     * Distinct years that appear in any organization data source plus the
     * current year, oldest first.
     *
     * @param  list<int>  $propertyIds
     * @return list<int>
     */
    private function availableYears(Organization $organization, array $propertyIds): array
    {
        return collect()
            ->concat($propertyIds !== [] ? Lease::query()->whereIn('property_id', $propertyIds)->pluck('starts_at') : [])
            ->concat($propertyIds !== [] ? MaintenanceRequest::query()->whereIn('property_id', $propertyIds)->pluck('created_at') : [])
            ->concat(Expense::query()->where('organization_id', $organization->id)->where('expenseable_type', Property::class)->whereIn('expenseable_id', $propertyIds)->pluck('spent_on'))
            ->push(now())
            ->map(fn ($value) => (int) value($value)->format('Y'))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Active leases ending within 60 days (max 5) across the accessible
     * properties, for the dashboard card.
     *
     * @param  list<int>  $propertyIds
     * @return array<int, array{name: string, occupant: string|null, ends_at: string|null, days_left: int}>
     */
    private function expiringLeases(array $propertyIds): array
    {
        if ($propertyIds === []) {
            return [];
        }

        return Lease::query()
            ->whereIn('property_id', $propertyIds)
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->whereBetween('ends_at', [now()->toDateString(), now()->addDays(60)->toDateString()])
            ->with(['property:id,name', 'person:id,first_name,last_name'])
            ->orderBy('ends_at')
            ->limit(5)
            ->get()
            ->map(fn (Lease $lease): array => [
                'name' => $lease->property?->name ?? 'Unknown property',
                'occupant' => trim(($lease->person?->first_name ?? '').' '.($lease->person?->last_name ?? '')),
                'ends_at' => $lease->ends_at?->toDateString(),
                'days_left' => now()->startOfDay()->diffInDays($lease->ends_at->startOfDay()),
            ])
            ->all();
    }

    /**
     * Who owes what, worst first: overdue active leases with the amount
     * still outstanding and how long it has waited, capped for the card.
     * One payments aggregate covers the whole batch (see
     * RentArrearsService::balancesFor); names ride along eagerly so the
     * listing never queries per row. Totals sum as-reported — matching the
     * rent-potential convention, which likewise assumes one currency.
     *
     * @param  list<int>  $propertyIds
     * @return array{total: string, count: int, leases: list<array{id: int, occupant: string, unit: string|null, property: string, outstanding: string, days_overdue: int, currency: string|null}>}
     */
    private function overdueLeases(array $propertyIds, int $limit = 8): array
    {
        if ($propertyIds === []) {
            return ['total' => '0.00', 'count' => 0, 'leases' => []];
        }

        $leases = Lease::query()
            ->whereIn('property_id', $propertyIds)
            ->where('status', 'active')
            ->where(function ($query): void {
                $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', now()->toDateString());
            })
            ->with(['property:id,name', 'person:id,first_name,last_name', 'unit:id,name'])
            ->get();

        $balances = app(RentArrearsService::class)->balancesFor($leases);

        $overdue = collect($balances)
            ->filter(fn (array $balance): bool => $balance['overdue'])
            ->sort(fn (array $a, array $b): int => bccomp((string) $b['outstanding'], (string) $a['outstanding'], 2))
            ->values();

        $total = '0.00';

        foreach ($overdue as $balance) {
            $total = bcadd($total, (string) $balance['outstanding'], 2);
        }

        return [
            'total' => $total,
            'count' => $overdue->count(),
            'leases' => $overdue->take($limit)->map(fn (array $balance): array => [
                'id' => $balance['lease']->id,
                'occupant' => trim(($balance['lease']->person?->first_name ?? '').' '.($balance['lease']->person?->last_name ?? '')),
                'unit' => $balance['lease']->unit?->name,
                'property' => $balance['lease']->property?->name ?? 'Unknown property',
                'outstanding' => $balance['outstanding'],
                'days_overdue' => $balance['days_overdue'],
                'currency' => $balance['lease']->currency,
            ])->values()->all(),
        ];
    }

    /**
     * The three landlord questions in one payload: who hasn't paid (worst
     * first, capped), what's empty (vacant units with their property),
     * what broke (open maintenance, urgent first). Everything scoped to
     * the accessible properties.
     *
     * @param  list<int>  $propertyIds
     * @param  list<array{id: int, occupant: string, unit: string|null, property: string, outstanding: string, days_overdue: int, currency: string|null}>  $overdueLeases
     * @return array{arrears: list<array{id: int, occupant: string, unit: string|null, property: string, outstanding: string, days_overdue: int, currency: string|null}>, vacant_units: list<array{id: int, unit: string, property: string}>, open_issues: list<array{id: int, title: string, unit: string|null, property: string, priority: string, age_days: int}>}
     */
    private function landlordAnswers(Organization $organization, array $propertyIds, array $overdueLeases): array
    {
        $vacantUnits = $propertyIds === []
            ? []
            : Unit::query()
                ->whereIn('property_id', $propertyIds)
                ->where('status', 'vacant')
                ->with('property:id,name')
                ->orderBy('name')
                ->limit(10)
                ->get(['id', 'name', 'property_id'])
                ->map(fn (Unit $unit): array => [
                    'id' => $unit->id,
                    'unit' => $unit->name,
                    'property' => $unit->property?->name ?? 'Unknown property',
                ])
                ->all();

        $openIssues = $propertyIds === []
            ? []
            : MaintenanceRequest::query()
                ->where('organization_id', $organization->id)
                ->whereIn('property_id', $propertyIds)
                ->whereIn('status', ['opened', 'assigned', 'in_progress'])
                ->with(['property:id,name', 'unit:id,name'])
                ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")
                ->orderByDesc('created_at')
                ->limit(10)
                ->get(['id', 'title', 'property_id', 'unit_id', 'priority', 'status', 'created_at'])
                ->map(fn (MaintenanceRequest $request): array => [
                    'id' => $request->id,
                    'title' => $request->title,
                    'unit' => $request->unit?->name,
                    'property' => $request->property?->name ?? 'Unknown property',
                    'priority' => $request->priority,
                    'age_days' => $request->created_at->diffInDays(now()),
                ])
                ->all();

        return [
            'arrears' => array_slice($overdueLeases, 0, 5),
            'vacant_units' => $vacantUnits,
            'open_issues' => $openIssues,
        ];
    }

    /**
     * Deterministic predictive flags scoped to the accessible properties:
     * stale urgent maintenance and per-property expense outliers.
     *
     * @param  list<int>  $propertyIds
     * @return array<int, array{severity: string, message: string}>
     */
    private function predictiveFlags(Organization $organization, array $propertyIds): array
    {
        if ($propertyIds === []) {
            return [];
        }

        $flags = [];

        $staleUrgent = MaintenanceRequest::query()
            ->whereIn('property_id', $propertyIds)
            ->where('priority', 'urgent')
            ->whereIn('status', ['opened', 'assigned', 'in_progress'])
            ->where('created_at', '<', now()->subDays(7))
            ->count();

        if ($staleUrgent > 0) {
            $flags[] = [
                'severity' => 'high',
                'message' => "{$staleUrgent} urgent maintenance request".($staleUrgent > 1 ? 's have' : ' has').' been open for over a week.',
            ];
        }

        // Ended tenancies still holding a deposit with no refund in flight:
        // the money sits idle until someone requests or returns it.
        $heldDeposits = Lease::query()
            ->whereIn('property_id', $propertyIds)
            ->where('status', 'ended')
            ->where('deposit', '>', 0)
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('deposit_refunds')
                    ->whereColumn('deposit_refunds.lease_id', 'leases.id')
                    ->whereIn('deposit_refunds.status', [
                        DepositRefundStatus::Pending->value,
                        DepositRefundStatus::AwaitingInspection->value,
                        DepositRefundStatus::InReview->value,
                        DepositRefundStatus::Approved->value,
                    ]);
            })
            ->count();

        if ($heldDeposits > 0) {
            $flags[] = [
                'severity' => 'medium',
                'message' => "{$heldDeposits} ended ".($heldDeposits > 1 ? 'leases hold' : 'lease holds').' a deposit with no refund requested.',
            ];
        }

        // Tenant move-out notices waiting for acknowledgement, earliest first.
        $pendingNotices = MoveOutNotice::query()
            ->where('move_out_notices.organization_id', $organization->id)
            ->where('move_out_notices.status', MoveOutNoticeStatus::Pending->value)
            ->whereHas('lease', fn ($lease) => $lease
                ->whereIn('property_id', $propertyIds)
                ->where('status', 'active'))
            ->orderBy('move_out_notices.move_out_date')
            ->get(['move_out_notices.move_out_date']);

        if ($pendingNotices->isNotEmpty()) {
            $earliest = Carbon::parse($pendingNotices->first()->move_out_date)->toDateString();
            $count = $pendingNotices->count();
            $flags[] = [
                'severity' => 'high',
                'message' => "{$count} move-out notice".($count > 1 ? 's need' : ' needs')." acknowledgement (earliest move-out: {$earliest}).",
            ];
        }

        $recent = Expense::query()
            ->where('organization_id', $organization->id)
            ->where('expenseable_type', Property::class)
            ->whereIn('expenseable_id', $propertyIds)
            ->orderByDesc('spent_on')
            ->limit(50)
            ->get(['expenseable_id', 'category', 'amount', 'spent_on']);

        foreach ($recent as $expense) {
            $average = (float) Expense::query()
                ->where('organization_id', $organization->id)
                ->where('expenseable_type', Property::class)
                ->where('expenseable_id', $expense->expenseable_id)
                ->where('category', $expense->category)
                ->whereKeyNot($expense->id)
                ->avg('amount');

            if ($average > 0 && (float) $expense->amount > $average * 2) {
                $flags[] = [
                    'severity' => 'medium',
                    'message' => ucfirst((string) $expense->category).' expense of '.number_format((float) $expense->amount, 2)
                        .' is more than double the usual for this asset.',
                ];

                if (count($flags) >= 5) {
                    break;
                }
            }
        }

        return $flags;
    }

    /**
     * @return list<string>
     */
    private function axisLabels(int $year, ?int $month): array
    {
        if ($month === null) {
            return ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        }

        $daysInMonth = (int) Carbon::createFromDate($year, $month, 1)->daysInMonth;

        return array_map(fn (int $day) => (string) $day, range(1, $daysInMonth));
    }

    private function formatKey(CarbonInterface $date, ?int $month): string
    {
        return $month === null ? $date->format('M') : $date->format('j');
    }

    /**
     * @param  list<string>  $axisLabels
     * @param  array<string, array<string, float|int>>  $series
     * @return array<int, array<string, float|int|string>>
     */
    private function combineAxis(array $axisLabels, array $series): array
    {
        return collect($axisLabels)
            ->map(function (string $label) use ($series): array {
                $row = ['label' => $label];

                foreach ($series as $key => $map) {
                    $row[$key] = (float) ($map[$label] ?? 0);
                }

                return $row;
            })
            ->all();
    }
}
