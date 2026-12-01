<?php

namespace App\Services\Reporting;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\FxRate;
use App\Models\LandParcel;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Unit;
use App\Services\RentArrearsService;
use App\Support\Fx;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Deterministic report datasets for the Reports section. Every method
 * returns the same envelope so one generic table renderer (+ CSV/print)
 * can serve all four reports:
 *
 *   ['title', 'columns' => [{key,label}], 'rows' => [assoc], 'summary' => [label => value]]
 *
 * Date ranges apply to the natural time axis of each dataset.
 */
class ReportService
{
    public const TYPES = ['occupancy', 'leases', 'expenses', 'maintenance', 'market', 'rent_collection', 'arrears_ageing', 'property_pl'];

    /**
     * @param  array<int>|null  $propertyIds  Accessible properties; null skips the scoping filter (owner-wide reads).
     * @param  array<int>|null  $parcelIds  Accessible land parcels; null skips the scoping filter.
     */
    public function __construct(
        private int $organizationId,
        private ?array $propertyIds = null,
        private ?array $parcelIds = null,
        private ?int $branchId = null,
    ) {}

    /**
     * @param  string|null  $from  Y-m-d, null = unbounded
     * @param  string|null  $to  Y-m-d, null = unbounded
     */
    public function build(string $type, ?string $from, ?string $to): array
    {
        // The three heavy datasets price every due date and bucket every
        // lease, so they cache per org+scope+range for five minutes
        // (database store today, Redis transparently later). Fresh rows
        // are at most five minutes stale; the light datasets always read
        // live.
        if (in_array($type, ['rent_collection', 'arrears_ageing', 'property_pl'], true)) {
            return Cache::remember($this->cacheKey($type, $from, $to), now()->addMinutes(5), fn (): array => $this->buildUncached($type, $from, $to));
        }

        return $this->buildUncached($type, $from, $to);
    }

    /**
     * @param  string|null  $from  Y-m-d, null = unbounded
     * @param  string|null  $to  Y-m-d, null = unbounded
     */
    private function buildUncached(string $type, ?string $from, ?string $to): array
    {
        return match ($type) {
            'occupancy' => $this->occupancy(),
            'leases' => $this->leases($from, $to),
            'expenses' => $this->expenses($from, $to),
            'maintenance' => $this->maintenance($from, $to),
            'market' => $this->market(),
            'rent_collection' => $this->rentCollection($from, $to),
            'arrears_ageing' => $this->arrearsAgeing(),
            'property_pl' => $this->propertyPl($from, $to),
            default => abort(422, 'Unknown report type.'),
        };
    }

    private function cacheKey(string $type, ?string $from, ?string $to): string
    {
        $scope = [
            'properties' => $this->scopedPropertyIds() ?? [],
            'parcels' => $this->scopedParcelIds() ?? [],
            'branch' => $this->branchId,
        ];

        return 'reports:'.implode(':', [$this->organizationId, $type, $from ?? '-', $to ?? '-', sha1(json_encode($scope) ?: '')]);
    }

    // ── Scoping ─────────────────────────────────────────────────────────

    /**
     * Property ids this report may read: the staff accessible set,
     * narrowed to the selected branch when one is set. Null means the
     * whole organization (owner-wide reads such as the board pack).
     *
     * @return array<int>|null
     */
    private function scopedPropertyIds(): ?array
    {
        $ids = $this->propertyIds;

        if ($this->branchId !== null) {
            $branchIds = Property::query()
                ->where('organization_id', $this->organizationId)
                ->where('branch_id', $this->branchId)
                ->pluck('id')
                ->all();

            $ids = $ids === null ? $branchIds : array_values(array_intersect($ids, $branchIds));
        }

        return $ids;
    }

    /**
     * @return array<int>|null
     */
    private function scopedParcelIds(): ?array
    {
        $ids = $this->parcelIds;

        if ($this->branchId !== null) {
            $branchIds = LandParcel::query()
                ->where('organization_id', $this->organizationId)
                ->where('branch_id', $this->branchId)
                ->pluck('id')
                ->all();

            $ids = $ids === null ? $branchIds : array_values(array_intersect($ids, $branchIds));
        }

        return $ids;
    }

    /**
     * Branch label for titles, or null when the whole organization reads.
     */
    private function branchName(): ?string
    {
        if ($this->branchId === null) {
            return null;
        }

        return Branch::query()
            ->where('organization_id', $this->organizationId)
            ->whereKey($this->branchId)
            ->value('name');
    }

    // ── Occupancy ─────────────────────────────────────────────────────────

    private function occupancy(): array
    {
        $propertyIds = $this->scopedPropertyIds();
        $parcelIds = $this->scopedParcelIds();

        $properties = Property::query()
            ->where('organization_id', $this->organizationId)
            ->whereNull('deleted_at')
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('id', $propertyIds))
            ->with('units:id,property_id,status')
            ->get(['id', 'name']);

        $parcelQuery = LandParcel::query()->where('organization_id', $this->organizationId);
        $parcelsExist = (clone $parcelQuery)
            ->when($parcelIds !== null, fn ($query) => $query->whereIn('id', $parcelIds))
            ->exists();

        $rows = $properties->map(fn (Property $property): array => [
            'asset' => $property->name,
            'type' => 'Property',
            'total_units' => $property->units->count(),
            'vacant' => $property->units->where('status', 'vacant')->count(),
            'occupied' => $property->units->where('status', 'occupied')->count(),
        ])->all();

        if ($parcelsExist) {
            $parcelCount = (clone $parcelQuery)
                ->when($parcelIds !== null, fn ($query) => $query->whereIn('id', $parcelIds))
                ->count();

            $rows[] = [
                'asset' => $parcelCount.' land parcel(s)',
                'type' => 'LandParcel',
                'total_units' => '—',
                'vacant' => '—',
                'occupied' => '—',
            ];
        }

        return [
            'title' => 'Occupancy report',
            'columns' => [
                ['key' => 'asset', 'label' => 'Asset'],
                ['key' => 'type', 'label' => 'Type'],
                ['key' => 'total_units', 'label' => 'Units'],
                ['key' => 'vacant', 'label' => 'Vacant'],
                ['key' => 'occupied', 'label' => 'Occupied'],
            ],
            'rows' => $rows,
            'summary' => [],
        ];
    }

    // ── Lease pipeline ────────────────────────────────────────────────────

    private function leases(?string $from, ?string $to): array
    {
        $propertyIds = $this->scopedPropertyIds();

        $query = Lease::query()
            ->where('organization_id', $this->organizationId)
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->when($from, fn ($query) => $query->where('starts_at', '>=', $from))
            ->when($to, fn ($query) => $query->where('starts_at', '<=', $to))
            ->with(['unit:id,name', 'person:id,first_name,last_name'])
            ->orderByDesc('starts_at');

        $leases = $query->get();

        $activeCount = $leases->where('status', 'active')->whereNull('ends_at')->count();

        return [
            'title' => 'Lease pipeline',
            'columns' => [
                ['key' => 'unit', 'label' => 'Unit'],
                ['key' => 'occupant', 'label' => 'Occupant'],
                ['key' => 'rent', 'label' => 'Rent'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'starts_at', 'label' => 'Start'],
                ['key' => 'ends_at', 'label' => 'End'],
            ],
            'rows' => $leases->map(fn (Lease $lease): array => [
                'unit' => $lease->unit?->name,
                'occupant' => trim(($lease->person?->first_name ?? '').' '.($lease->person?->last_name ?? '')),
                'rent' => $lease->rent_amount !== null
                    ? number_format((float) $lease->rent_amount, 2).' '.($lease->currency ?? '')
                    : '—',
                'status' => $lease->status,
                'starts_at' => $lease->starts_at?->toDateString(),
                'ends_at' => $lease->ends_at?->toDateString() ?? ($lease->status === 'active' ? 'Open-ended' : '—'),
            ])->all(),
            'summary' => [
                'Total leases' => $leases->count(),
                'Active (open-ended)' => $activeCount,
            ],
        ];
    }

    // ── Expenses ──────────────────────────────────────────────────────────

    private function expenses(?string $from, ?string $to): array
    {
        $propertyIds = $this->scopedPropertyIds();
        $parcelIds = $this->scopedParcelIds();

        $query = Expense::query()
            ->where('organization_id', $this->organizationId)
            ->when($propertyIds !== null || $parcelIds !== null, function ($query) use ($propertyIds, $parcelIds): void {
                $query->where(function ($query) use ($propertyIds, $parcelIds): void {
                    if ($propertyIds !== null) {
                        $query->orWhere(function ($query) use ($propertyIds): void {
                            $query->where('expenseable_type', Property::class)->whereIn('expenseable_id', $propertyIds);
                        })->orWhereIn('unit_id', Unit::query()->whereIn('property_id', $propertyIds)->pluck('id'));
                    }

                    if ($parcelIds !== null) {
                        $query->orWhere(function ($query) use ($parcelIds): void {
                            $query->where('expenseable_type', LandParcel::class)->whereIn('expenseable_id', $parcelIds);
                        });
                    }
                });
            })
            ->when($from, fn ($query) => $query->where('spent_on', '>=', $from))
            ->when($to, fn ($query) => $query->where('spent_on', '<=', $to))
            ->with(['unit:id,name'])
            ->orderByDesc('spent_on');

        $expenses = $query->get(['id', 'expenseable_type', 'expenseable_id', 'unit_id', 'category', 'amount', 'currency', 'spent_on', 'notes']);

        $assetNames = $this->assetNamesFor($expenses);

        $summary = ['Entries' => $expenses->count()];
        $this->addCurrencySummaries($summary, $expenses->map(fn (Expense $expense): array => [
            'amount' => (string) $expense->amount,
            'currency' => (string) ($expense->currency ?? 'KES'),
        ])->all(), 'Total expenses');

        return [
            'title' => 'Expenses report',
            'columns' => [
                ['key' => 'spent_on', 'label' => 'Date'],
                ['key' => 'asset', 'label' => 'Asset'],
                ['key' => 'unit', 'label' => 'Unit'],
                ['key' => 'category', 'label' => 'Category'],
                ['key' => 'amount', 'label' => 'Amount'],
                ['key' => 'notes', 'label' => 'Notes'],
            ],
            'rows' => $expenses->map(fn (Expense $expense): array => [
                'spent_on' => $expense->spent_on?->toDateString(),
                'asset' => $assetNames[$expense->expenseable_type.'#'.$expense->expenseable_id] ?? '—',
                'unit' => $expense->unit?->name ?? '—',
                'category' => $expense->category,
                'amount' => number_format((float) $expense->amount, 2).' '.($expense->currency ?? ''),
                'notes' => $expense->notes,
            ])->all(),
            'summary' => $summary,
        ];
    }

    // ── Maintenance ───────────────────────────────────────────────────────

    private function maintenance(?string $from, ?string $to): array
    {
        $propertyIds = $this->scopedPropertyIds();

        $requests = MaintenanceRequest::query()
            ->where('organization_id', $this->organizationId)
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->when($from, fn ($query) => $query->where('created_at', '>=', CarbonImmutable::parse($from)->startOfDay()))
            ->when($to, fn ($query) => $query->where('created_at', '<=', CarbonImmutable::parse($to)->endOfDay()))
            ->with(['unit:id,name', 'assignee:id,name'])
            ->orderByDesc('created_at')
            ->get();

        $resolved = $requests->filter(fn (MaintenanceRequest $r) => $r->resolved_at !== null);
        $avgDays = $resolved->isNotEmpty()
            ? round($resolved->avg(fn (MaintenanceRequest $r) => $r->created_at->diffInDays($r->resolved_at)), 1)
            : null;

        return [
            'title' => 'Maintenance report',
            'columns' => [
                ['key' => 'created_at', 'label' => 'Raised'],
                ['key' => 'title', 'label' => 'Request'],
                ['key' => 'unit', 'label' => 'Unit'],
                ['key' => 'priority', 'label' => 'Priority'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'assignee', 'label' => 'Assigned to'],
                ['key' => 'days_to_resolve', 'label' => 'Days to resolve'],
            ],
            'rows' => $requests->map(fn (MaintenanceRequest $request): array => [
                'created_at' => $request->created_at?->toDateString(),
                'title' => $request->title,
                'unit' => $request->unit?->name ?? '—',
                'priority' => $request->priority,
                'status' => str_replace('_', ' ', $request->status),
                'assignee' => $request->assignee?->name ?? 'Unassigned',
                'days_to_resolve' => $request->resolved_at
                    ? $request->created_at->diffInDays($request->resolved_at)
                    : '—',
            ])->all(),
            'summary' => [
                'Requests' => $requests->count(),
                'Resolved' => $resolved->count(),
                'Avg days to resolve' => $avgDays ?? '—',
            ],
        ];
    }

    // ── Market (internal portfolio analysis) ──────────────────────────────

    /**
     * Internal market analysis: per-property occupancy and current rent
     * levels derived from active leases. No external data required.
     */
    private function market(): array
    {
        $propertyIds = $this->scopedPropertyIds();

        $properties = Property::query()
            ->where('organization_id', $this->organizationId)
            ->whereNull('deleted_at')
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('id', $propertyIds))
            ->with(['units:id,property_id,status'])
            ->get(['id', 'name']);

        $rentByProperty = Lease::query()
            ->where('organization_id', $this->organizationId)
            ->where('status', 'active')
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->select(
                'property_id',
                'currency',
                DB::raw('avg(rent_amount) as avg_rent'),
                DB::raw('min(rent_amount) as min_rent'),
                DB::raw('max(rent_amount) as max_rent'),
                DB::raw('count(*) as leases'),
            )
            ->groupBy('property_id', 'currency')
            ->get()
            ->groupBy('property_id');

        $rows = $properties->map(function (Property $property) use ($rentByProperty): array {
            $units = $property->units;
            $total = $units->count();
            $occupied = $units->where('status', 'occupied')->count();
            $rents = $rentByProperty->get($property->id, collect());

            // Rents never mix across currencies: each currency reads alone.
            $avgRents = $rents->map(fn ($row): string => number_format((float) $row->avg_rent, 0).' '.($row->currency ?? ''))->all();
            $ranges = $rents->map(fn ($row): string => number_format((float) $row->min_rent, 0).' – '.number_format((float) $row->max_rent, 0).' '.($row->currency ?? ''))->all();

            return [
                'asset' => $property->name,
                'units' => $total,
                'occupied' => $occupied,
                'occupancy_pct' => $total > 0 ? round(($occupied / $total) * 100).'%' : '—',
                'active_leases' => $rents->sum('leases'),
                'avg_rent' => $avgRents === [] ? '—' : implode(' · ', $avgRents),
                'min_max_rent' => $ranges === [] ? '—' : implode(' · ', $ranges),
            ];
        })->all();

        return [
            'title' => 'Internal market analysis',
            'columns' => [
                ['key' => 'asset', 'label' => 'Asset'],
                ['key' => 'units', 'label' => 'Units'],
                ['key' => 'occupied', 'label' => 'Occupied'],
                ['key' => 'occupancy_pct', 'label' => 'Occupancy'],
                ['key' => 'active_leases', 'label' => 'Active leases'],
                ['key' => 'avg_rent', 'label' => 'Avg rent'],
                ['key' => 'min_max_rent', 'label' => 'Rent range'],
            ],
            'rows' => $rows,
            'summary' => [],
        ];
    }

    // ── Rent collection ─────────────────────────────────────────────────

    /**
     * Expected rent (scheduled dues in range, priced at the rent in effect
     * that day) versus received rent payments, grouped by currency. Match
     * rates only compare within one currency — never across them.
     */
    private function rentCollection(?string $from, ?string $to): array
    {
        $propertyIds = $this->scopedPropertyIds();

        $leases = Lease::query()
            ->where('organization_id', $this->organizationId)
            ->where('status', 'active')
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->with(['unit:id,name', 'person:id,first_name,last_name', 'property:id,name'])
            ->orderBy('property_id')
            ->get(['id', 'organization_id', 'property_id', 'unit_id', 'person_id', 'rent_amount', 'currency', 'rent_frequency', 'rent_due_day', 'rent_due_weekday', 'rent_due_month', 'starts_at', 'ends_at']);

        $rangeFrom = $from !== null ? CarbonImmutable::parse($from)->startOfDay() : CarbonImmutable::parse($leases->min('starts_at') ?? now()->toDateString())->startOfDay();
        $rangeTo = $to !== null ? CarbonImmutable::parse($to)->endOfDay() : now()->endOfDay();

        $arrears = app(RentArrearsService::class);

        $collectedByLeaseCurrency = Payment::query()
            ->where('organization_id', $this->organizationId)
            ->where('status', 'received')
            ->where('type', 'rent')
            ->whereIn('lease_id', $leases->modelKeys())
            ->whereDate('paid_on', '>=', $rangeFrom->toDateString())
            ->whereDate('paid_on', '<=', $rangeTo->toDateString())
            ->groupBy('lease_id', 'currency')
            ->selectRaw('lease_id, currency, SUM(amount) as total')
            ->get();

        $collectedLookup = [];

        foreach ($collectedByLeaseCurrency as $row) {
            $collectedLookup[$row->lease_id][strtoupper((string) $row->currency)] = number_format((float) $row->total, 2, '.', '');
        }

        $expectedByCurrency = [];
        $collectedByCurrency = [];

        $rows = $leases->map(function (Lease $lease) use ($arrears, $rangeFrom, $rangeTo, $collectedLookup, &$expectedByCurrency, &$collectedByCurrency): array {
            $currency = strtoupper((string) ($lease->currency ?? 'KES'));
            $expected = $arrears->rentDueInRange($lease, $rangeFrom, $rangeTo);
            $collected = $collectedLookup[$lease->id][$currency] ?? '0.00';

            $expectedByCurrency[$currency] = bcadd($expectedByCurrency[$currency] ?? '0.00', $expected, 2);
            $collectedByCurrency[$currency] = bcadd($collectedByCurrency[$currency] ?? '0.00', $collected, 2);

            $rate = bccomp($expected, '0', 2) === 1
                ? round(((float) $collected / (float) $expected) * 100, 1).'%'
                : '—';

            return [
                'occupant' => trim(($lease->person?->first_name ?? '').' '.($lease->person?->last_name ?? '')) ?: '—',
                'unit' => $lease->unit?->name ?? '—',
                'property' => $lease->property?->name ?? '—',
                'currency' => $currency,
                'expected' => $this->moneyCell($expected, $currency),
                'collected' => $this->moneyCell($collected, $currency),
                'match_rate' => $rate,
            ];
        })->all();

        $summary = [];
        $this->addPairedSummaries($summary, $expectedByCurrency, $collectedByCurrency, 'Expected', 'Collected');

        return [
            'title' => 'Rent collection'.$this->branchSuffix(),
            'columns' => [
                ['key' => 'occupant', 'label' => 'Occupant'],
                ['key' => 'unit', 'label' => 'Unit'],
                ['key' => 'property', 'label' => 'Property'],
                ['key' => 'currency', 'label' => 'Currency'],
                ['key' => 'expected', 'label' => 'Expected'],
                ['key' => 'collected', 'label' => 'Collected'],
                ['key' => 'match_rate', 'label' => 'Match rate'],
            ],
            'rows' => $rows,
            'summary' => $summary,
        ];
    }

    // ── Arrears ageing ──────────────────────────────────────────────────

    /**
     * Active-lease balances bucketed by days overdue, one row per
     * bucket-per-currency so finance can export ageing per currency.
     * Outstanding nets only same-currency payments.
     */
    private function arrearsAgeing(): array
    {
        $organization = Organization::query()->whereKey($this->organizationId)->first(['id']);

        abort_unless($organization !== null, 404);

        $buckets = app(RentArrearsService::class)->ageingByCurrency($organization, $this->scopedPropertyIds());

        $rows = [];

        foreach ($buckets as $bucket => $data) {
            if ($data['leases'] === 0) {
                continue;
            }

            foreach ($data['by_currency'] as $currency => $outstanding) {
                $rows[] = [
                    'bucket' => $bucket === 'current' ? 'Current' : $bucket.' days',
                    'currency' => $currency,
                    'leases' => $data['leases'],
                    'outstanding' => $this->moneyCell($outstanding, $currency),
                    'kes_equivalent' => $this->moneyCell(Fx::toKes($outstanding, $currency), 'KES'),
                ];
            }
        }

        $summary = [];
        $totals = [];

        foreach ($buckets as $data) {
            foreach ($data['by_currency'] as $currency => $outstanding) {
                $totals[$currency] = bcadd($totals[$currency] ?? '0.00', $outstanding, 2);
            }
        }

        $this->addCurrencySummaries($summary, array_map(
            fn ($currency, $total): array => ['amount' => $total, 'currency' => $currency],
            array_keys($totals),
            array_values($totals),
        ), 'Total arrears');

        return [
            'title' => 'Arrears ageing'.$this->branchSuffix(),
            'columns' => [
                ['key' => 'bucket', 'label' => 'Bucket'],
                ['key' => 'currency', 'label' => 'Currency'],
                ['key' => 'leases', 'label' => 'Leases'],
                ['key' => 'outstanding', 'label' => 'Outstanding'],
                ['key' => 'kes_equivalent', 'label' => '≈ KES'],
            ],
            'rows' => $rows,
            'summary' => $summary,
        ];
    }

    // ── Property P&L ────────────────────────────────────────────────────

    /**
     * Per-property, per-currency profit and loss: rent + utility + fee
     * takings minus property-attributed expenses. Rows never mix
     * currencies; the summary buckets by currency with an FX table.
     */
    private function propertyPl(?string $from, ?string $to): array
    {
        $propertyIds = $this->scopedPropertyIds();

        $properties = Property::query()
            ->where('organization_id', $this->organizationId)
            ->whereNull('deleted_at')
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('id', $propertyIds))
            ->with('branch:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id']);

        $leaseIds = Lease::query()
            ->where('organization_id', $this->organizationId)
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->pluck('id');

        $takings = Payment::query()
            ->where('payments.organization_id', $this->organizationId)
            ->where('payments.status', 'received')
            ->whereIn('payments.type', ['rent', 'utility', 'fee'])
            ->whereIn('payments.lease_id', $leaseIds)
            ->when($from, fn ($query) => $query->whereDate('payments.paid_on', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('payments.paid_on', '<=', $to))
            ->join('leases', 'leases.id', '=', 'payments.lease_id')
            ->groupBy('leases.property_id', 'payments.type', 'payments.currency')
            ->selectRaw('leases.property_id, payments.type, payments.currency, SUM(payments.amount) as total')
            ->get();

        $unitPropertyIds = Unit::query()
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->pluck('property_id', 'id');

        $expenseQuery = Expense::query()
            ->where('organization_id', $this->organizationId)
            ->when($from, fn ($query) => $query->where('spent_on', '>=', $from))
            ->when($to, fn ($query) => $query->where('spent_on', '<=', $to));

        if ($propertyIds !== null) {
            $expenseQuery->where(function ($query) use ($propertyIds): void {
                $query->where(function ($query) use ($propertyIds): void {
                    $query->where('expenseable_type', Property::class)->whereIn('expenseable_id', $propertyIds);
                })->orWhereIn('unit_id', Unit::query()->whereIn('property_id', $propertyIds)->pluck('id'));
            });
        }

        $costs = $expenseQuery
            ->groupBy('expenseable_type', 'expenseable_id', 'unit_id', 'currency')
            ->selectRaw('expenseable_type, expenseable_id, unit_id, currency, SUM(amount) as total')
            ->get();

        $takingLookup = [];
        $currencies = [];

        foreach ($takings as $taking) {
            $currency = strtoupper((string) $taking->currency);
            $takingLookup[$taking->property_id][$taking->type][$currency] = number_format((float) $taking->total, 2, '.', '');
            $currencies[$currency] = true;
        }

        $costLookup = [];

        foreach ($costs as $cost) {
            $propertyId = $cost->expenseable_type === Property::class
                ? $cost->expenseable_id
                : $unitPropertyIds->get($cost->unit_id);

            if ($propertyId === null) {
                continue;
            }

            $currency = strtoupper((string) $cost->currency);
            $amount = number_format((float) $cost->total, 2, '.', '');
            $costLookup[$propertyId][$currency] = bcadd($costLookup[$propertyId][$currency] ?? '0.00', $amount, 2);
            $currencies[$currency] = true;
        }

        $rows = [];
        $netByCurrency = [];

        foreach ($properties as $property) {
            $propertyCurrencies = array_unique(array_merge(
                array_keys($takingLookup[$property->id]['rent'] ?? []),
                array_keys($takingLookup[$property->id]['utility'] ?? []),
                array_keys($takingLookup[$property->id]['fee'] ?? []),
                array_keys($costLookup[$property->id] ?? []),
            ));

            foreach ($propertyCurrencies as $currency) {
                $rent = $takingLookup[$property->id]['rent'][$currency] ?? '0.00';
                $utility = $takingLookup[$property->id]['utility'][$currency] ?? '0.00';
                $fees = $takingLookup[$property->id]['fee'][$currency] ?? '0.00';
                $costsTotal = $costLookup[$property->id][$currency] ?? '0.00';
                $net = bcsub(bcadd(bcadd($rent, $utility, 2), $fees, 2), $costsTotal, 2);

                $netByCurrency[$currency] = bcadd($netByCurrency[$currency] ?? '0.00', $net, 2);

                $rows[] = [
                    'property' => $property->name,
                    'branch' => $property->branch?->name ?? '—',
                    'currency' => $currency,
                    'rent_in' => $this->moneyCell($rent, $currency),
                    'utility_in' => $this->moneyCell($utility, $currency),
                    'fees_in' => $this->moneyCell($fees, $currency),
                    'expenses' => $this->moneyCell($costsTotal, $currency),
                    'net' => $this->moneyCell($net, $currency),
                ];
            }
        }

        $summary = [];

        foreach ($netByCurrency as $currency => $net) {
            $summary['Net ('.$currency.')'] = $this->moneyCell($net, $currency);
        }

        $this->addFxLines($summary, array_keys($currencies));

        return [
            'title' => 'Property P&L'.$this->branchSuffix(),
            'columns' => [
                ['key' => 'property', 'label' => 'Property'],
                ['key' => 'branch', 'label' => 'Branch'],
                ['key' => 'currency', 'label' => 'Currency'],
                ['key' => 'rent_in', 'label' => 'Rent in'],
                ['key' => 'utility_in', 'label' => 'Utility in'],
                ['key' => 'fees_in', 'label' => 'Fees in'],
                ['key' => 'expenses', 'label' => 'Expenses'],
                ['key' => 'net', 'label' => 'Net'],
            ],
            'rows' => $rows,
            'summary' => $summary,
        ];
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    /**
     * Map "Type#id" keys to display names for expense assets.
     *
     * @return array<string, string>
     */
    private function assetNamesFor($expenses): array
    {
        $propertyIds = $expenses->where('expenseable_type', Property::class)->pluck('expenseable_id')->unique();
        $parcelIds = $expenses->where('expenseable_type', LandParcel::class)->pluck('expenseable_id')->unique();

        $names = [];

        foreach (Property::whereIn('id', $propertyIds)->get(['id', 'name']) as $property) {
            $names[Property::class.'#'.$property->id] = $property->name;
        }

        foreach (LandParcel::whereIn('id', $parcelIds)->get(['id', 'name']) as $parcel) {
            $names[LandParcel::class.'#'.$parcel->id] = $parcel->name.' (land parcel)';
        }

        return $names;
    }

    /**
     * Display cell for a 2dp decimal string: thousands-separated with the
     * currency code, never a bare number finance has to guess about.
     */
    private function moneyCell(string $amount, string $currency): string
    {
        return number_format((float) $amount, 2).' '.$currency;
    }

    /**
     * Append one summary line per currency plus the FX table for every
     * non-KES currency present. Totals never cross currencies.
     *
     * @param  array<string, mixed>  $summary
     * @param  list<array{amount: string, currency: string}>  $money
     */
    private function addCurrencySummaries(array &$summary, array $money, string $label): void
    {
        $totals = [];

        foreach ($money as $item) {
            $currency = strtoupper($item['currency']);
            $totals[$currency] = bcadd($totals[$currency] ?? '0.00', number_format((float) $item['amount'], 2, '.', ''), 2);
        }

        foreach ($totals as $currency => $total) {
            $summary[$label.' ('.$currency.')'] = $this->moneyCell($total, $currency);
        }

        $this->addFxLines($summary, array_keys($totals));
    }

    /**
     * Paired expected/collected lines with a per-currency match rate.
     *
     * @param  array<string, mixed>  $summary
     * @param  array<string, string>  $expectedByCurrency
     * @param  array<string, string>  $collectedByCurrency
     */
    private function addPairedSummaries(array &$summary, array $expectedByCurrency, array $collectedByCurrency, string $expectedLabel, string $collectedLabel): void
    {
        foreach (array_keys($expectedByCurrency + $collectedByCurrency) as $currency) {
            $expected = $expectedByCurrency[$currency] ?? '0.00';
            $collected = $collectedByCurrency[$currency] ?? '0.00';

            $summary[$expectedLabel.' ('.$currency.')'] = $this->moneyCell($expected, $currency);
            $summary[$collectedLabel.' ('.$currency.')'] = $this->moneyCell($collected, $currency);
            $summary['Match rate ('.$currency.')'] = bccomp($expected, '0', 2) === 1
                ? round(((float) $collected / (float) $expected) * 100, 1).'%'
                : '—';
        }

        $this->addFxLines($summary, array_keys($expectedByCurrency + $collectedByCurrency));
    }

    /**
     * @param  array<string, mixed>  $summary
     * @param  list<string>  $currencies
     */
    private function addFxLines(array &$summary, array $currencies): void
    {
        foreach (array_unique(array_map(strtoupper(...), $currencies)) as $currency) {
            if ($currency === '' || $currency === 'KES') {
                continue;
            }

            $rate = FxRate::query()->where('currency', $currency)->value('rate_to_kes');

            if ($rate !== null) {
                $summary['FX '.$currency.' → KES'] = number_format((float) $rate, 2);
            }
        }
    }

    private function branchSuffix(): string
    {
        $name = $this->branchName();

        return $name === null ? '' : ' · '.$name;
    }
}
