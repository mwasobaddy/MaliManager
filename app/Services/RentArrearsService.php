<?php

namespace App\Services;

use App\Models\Lease;
use App\Models\LeaseRentChange;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\StatementSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Rent arrears: expected-vs-paid per active lease. Only `received`
 * payments count — pending and refunded never reduce a balance, and the
 * M-Pesa/card integration will write `received` automatically when it
 * lands, so no new status is needed for gateway money.
 *
 * Money stays decimal throughout (bcmath): the lease casts rent as
 * float, so it is normalized to a 2dp string at the boundary.
 */
class RentArrearsService extends Service
{
    /**
     * Balances for the given active leases, keyed by lease id. One
     * payments aggregate covers the whole batch — no per-lease queries.
     * Utility extras ride along as their own bucket (see balanceFor).
     *
     * @param  Collection<int, Lease>  $leases
     * @return array<int, array{lease: Lease, expected: string, expected_utility: string, paid: string, outstanding: string, overdue: bool, days_overdue: int, latest_due_date: ?string}>
     */
    public function balancesFor(Collection $leases): array
    {
        if ($leases->isEmpty()) {
            return [];
        }

        $leases->loadMissing('additionalCharges:id,lease_id,kind,amount,currency,is_active,consumed_at,created_at');

        $paidByLease = Payment::query()
            ->whereIn('lease_id', $leases->modelKeys())
            ->where('status', 'received')
            // Deposits are held, not earned: they never reduce what is owed.
            ->where('type', '!=', 'deposit')
            ->groupBy('lease_id')
            ->selectRaw('lease_id, SUM(amount) as total')
            ->pluck('total', 'lease_id');

        $balances = [];

        $ratesByLease = $this->ratesByLeases($leases);
        $snapshots = $this->latestSnapshots($leases);

        foreach ($leases as $lease) {
            $balances[$lease->id] = $this->balanceFor(
                $lease,
                (string) ($paidByLease->get($lease->id) ?? '0.00'),
                $ratesByLease[$lease->id] ?? null,
                $snapshots[$lease->id] ?? null,
            );
        }

        return $balances;
    }

    /**
     * Balance for a single lease (tenant dashboard, reminders). The paid
     * total can be supplied by the caller; otherwise it is queried.
     *
     * Expected totals price each due date at the rent in effect that day,
     * so a mid-lease amendment moves only future periods — history keeps
     * what it owed. The dated rates can be supplied by the caller (the
     * batch path loads them once); otherwise they are queried.
     *
     * @param  list<array{date: string, amount: string}>|null  $rates
     * @return array{lease: Lease, expected: string, expected_utility: string, paid: string, outstanding: string, overdue: bool, days_overdue: int, latest_due_date: ?string}
     */
    public function balanceFor(Lease $lease, ?string $paid = null, ?array $rates = null, ?StatementSnapshot $snapshot = null): array
    {
        $paid ??= (string) $lease->payments()->where('status', 'received')->where('type', '!=', 'deposit')->sum('amount');

        $dueDates = $this->dueDates($lease);
        $rates ??= $this->ratesForLease($lease);

        $expected = '0.00';

        foreach ($dueDates as $due) {
            $expected = bcadd($expected, $this->rateFor($rates, $due, $lease), 2);
        }

        $expectedUtility = $this->expectedUtility($lease, $dueDates);

        // A closed month is the baseline: its frozen total replaces the
        // historical recomputation, and only post-close rent/utility is
        // added. Payments after close already sit in the live total.
        $snapshot ??= $this->latestSnapshotFor($lease);

        if ($snapshot !== null) {
            $snapshotEnd = CarbonImmutable::create($snapshot->year, $snapshot->month, 1)->endOfMonth();
            $closedDueDates = $this->dueDates($lease, $snapshotEnd);
            $closedRent = '0.00';

            foreach ($closedDueDates as $due) {
                $closedRent = bcadd($closedRent, $this->rateFor($rates, $due, $lease), 2);
            }

            $closedUtility = $this->expectedUtility($lease, $closedDueDates, $snapshotEnd);

            $expected = bcadd((string) $snapshot->expected, bcsub($expected, $closedRent, 2), 2);
            $expectedUtility = bcsub($expectedUtility, $closedUtility, 2);
        }

        $outstanding = bcsub(bcadd($expected, $expectedUtility, 2), number_format((float) $paid, 2, '.', ''), 2);
        // Only active leases can be overdue: ended ones keep their final
        // balance for display, but nothing is due anymore.
        $overdue = $lease->isActive() && bccomp($outstanding, '0', 2) === 1 && $dueDates !== [];

        $latest = $dueDates === [] ? null : end($dueDates);

        return [
            'lease' => $lease,
            'expected' => $expected,
            'expected_utility' => $expectedUtility,
            'paid' => number_format((float) $paid, 2, '.', ''),
            'outstanding' => $outstanding,
            'overdue' => $overdue,
            'days_overdue' => $overdue && $latest !== null ? (int) $latest->diffInDays(now()) : 0,
            'latest_due_date' => $latest?->toDateString(),
        ];
    }

    /**
     * @param  Collection<int, Lease>  $leases
     * @return array<int, StatementSnapshot>
     */
    private function latestSnapshots(Collection $leases): array
    {
        if ($leases->isEmpty()) {
            return [];
        }

        $snapshots = [];

        foreach (StatementSnapshot::query()
            ->whereIn('lease_id', $leases->modelKeys())
            ->orderBy('year')
            ->orderBy('month')
            ->get() as $snapshot) {
            $snapshots[$snapshot->lease_id] = $snapshot;
        }

        return $snapshots;
    }

    private function latestSnapshotFor(Lease $lease): ?StatementSnapshot
    {
        return StatementSnapshot::query()
            ->where('lease_id', $lease->id)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first();
    }

    private function latestSnapshotOnOrBefore(Lease $lease, CarbonImmutable $asOf): ?StatementSnapshot
    {
        return StatementSnapshot::query()
            ->where('lease_id', $lease->id)
            ->where(function ($query) use ($asOf): void {
                $query->where('year', '<', $asOf->year)
                    ->orWhere(function ($query) use ($asOf): void {
                        $query->where('year', $asOf->year)->where('month', '<=', $asOf->month);
                    });
            })
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first();
    }

    /**
     * Utility money a lease owes on top of rent: active one-time extras
     * count once, active fixed extras count once per elapsed rent period
     * since the extra was created. Inactive extras never count, and
     * consumed one-time extras drop out. Currency follows the lease;
     * foreign-currency extras wait for conversion and are skipped.
     *
     * @param  list<CarbonImmutable>  $dueDates
     */
    private function expectedUtility(Lease $lease, array $dueDates, ?CarbonImmutable $asOf = null): string
    {
        $extras = $lease->relationLoaded('additionalCharges')
            ? $lease->additionalCharges
            : $lease->additionalCharges()->get(['id', 'lease_id', 'kind', 'amount', 'currency', 'is_active', 'consumed_at', 'created_at']);

        $total = '0.00';
        $currency = strtoupper((string) ($lease->currency ?? 'KES'));

        foreach ($extras as $extra) {
            if (! $extra->is_active || strtoupper((string) $extra->currency) !== $currency) {
                continue;
            }

            $amount = number_format((float) $extra->amount, 2, '.', '');

            if ($extra->kind === 'one_time') {
                if ($extra->consumed_at === null
                    && ($asOf === null || $extra->created_at === null || ! $extra->created_at->toImmutable()->greaterThan($asOf))) {
                    $total = bcadd($total, $amount, 2);
                }

                continue;
            }

            $periods = 0;
            foreach ($dueDates as $due) {
                if ($due->toDateString() >= $extra->created_at->toDateString()) {
                    $periods++;
                }
            }
            $total = bcadd($total, bcmul($amount, (string) $periods, 2), 2);
        }

        return $total;
    }

    /**
     * Allocate received money across due periods, oldest first. This is a
     * view over the same expected-vs-paid arithmetic, used by statements to
     * show opening/closing balances and per-period remaining amounts.
     *
     * @return array{periods: list<array{due_date: string, expected: string, paid: string, remaining: string, status: string}>, expected_total: string, paid_total: string, allocated_total: string, advance: string, outstanding: string}
     */
    public function allocationFor(Lease $lease, ?CarbonImmutable $until = null): array
    {
        $dueDates = $this->dueDates($lease, $until);
        $rates = $this->ratesForLease($lease);
        $periods = [];

        foreach ($dueDates as $due) {
            $periods[] = [
                'due_date' => $due->toDateString(),
                'expected' => $this->rateFor($rates, $due, $lease),
            ];
        }

        $utility = $this->expectedUtility($lease, $dueDates, $until);

        if ($periods !== [] && bccomp($utility, '0', 2) === 1) {
            $periods[0]['expected'] = bcadd($periods[0]['expected'], $utility, 2);
        }

        $expected = '0.00';
        foreach ($periods as $period) {
            $expected = bcadd($expected, $period['expected'], 2);
        }

        $paid = number_format((float) $lease->payments()
            ->where('status', 'received')
            ->where('type', '!=', 'deposit')
            ->when($until !== null, fn ($query) => $query->whereDate('paid_on', '<=', $until->toDateString()))
            ->sum('amount'), 2, '.', '');
        $remainingPaid = $paid;
        $allocated = '0.00';

        foreach ($periods as $index => $period) {
            $applied = bccomp($remainingPaid, $period['expected'], 2) === -1
                ? $remainingPaid
                : $period['expected'];

            $left = bcsub($period['expected'], $applied, 2);
            $periods[$index]['paid'] = $applied;
            $periods[$index]['remaining'] = $left;
            $periods[$index]['status'] = bccomp($left, '0', 2) === 0
                ? 'paid'
                : (bccomp($applied, '0', 2) === 1 ? 'partial' : 'pending');

            $remainingPaid = bcsub($remainingPaid, $applied, 2);
            $allocated = bcadd($allocated, $applied, 2);
        }

        return [
            'periods' => $periods,
            'expected_total' => $expected,
            'paid_total' => $paid,
            'allocated_total' => $allocated,
            'advance' => bccomp($remainingPaid, '0', 2) === 1 ? $remainingPaid : '0.00',
            'outstanding' => bcsub($expected, $allocated, 2),
        ];
    }

    /**
     * @return array{expected: string, paid: string, outstanding: string, advance: string}
     */
    public function balanceAt(Lease $lease, CarbonImmutable $asOf): array
    {
        $allocation = $this->allocationFor($lease, $asOf->endOfDay());
        $snapshot = $this->latestSnapshotOnOrBefore($lease, $asOf);

        if ($snapshot !== null) {
            $snapshotEnd = CarbonImmutable::create($snapshot->year, $snapshot->month, 1)->endOfMonth();

            if ($snapshotEnd->lessThan($asOf)) {
                $closed = $this->allocationFor($lease, $snapshotEnd->endOfDay());
                $expected = bcadd(
                    (string) $snapshot->expected,
                    bcsub($allocation['expected_total'], $closed['expected_total'], 2),
                    2,
                );
                $paid = $allocation['paid_total'];
                $outstanding = bcsub($expected, $paid, 2);

                return [
                    'expected' => $expected,
                    'paid' => $paid,
                    'outstanding' => bccomp($outstanding, '0', 2) === 1 ? $outstanding : '0.00',
                    'advance' => bccomp($outstanding, '0', 2) === -1 ? bcmul($outstanding, '-1', 2) : '0.00',
                ];
            }
        }

        return [
            'expected' => $allocation['expected_total'],
            'paid' => $allocation['paid_total'],
            'outstanding' => $allocation['outstanding'],
            'advance' => $allocation['advance'],
        ];
    }

    /**
     * The first due date with a balance still owing, or null when the lease
     * is paid up. Walks periods oldest-first, accumulating the per-period
     * rent against what was actually received — this is what the 1am flag
     * job stores as `overdue_since`.
     */
    public function firstOverdueDate(Lease $lease): ?CarbonImmutable
    {
        $dueDates = $this->dueDates($lease);

        if ($dueDates === []) {
            return null;
        }

        $rates = $this->ratesForLease($lease);
        $paid = number_format((float) $lease->payments()->where('status', 'received')->where('type', '!=', 'deposit')->sum('amount'), 2, '.', '');
        $expected = '0.00';

        foreach ($dueDates as $due) {
            $expected = bcadd($expected, $this->rateFor($rates, $due, $lease), 2);

            if (bccomp($expected, $paid, 2) === 1) {
                return $due;
            }
        }

        return null;
    }

    /**
     * Arrears ageing for the organization: active leases bucketed by how
     * far past due their oldest unpaid balance is. current holds leases
     * with nothing owing; 30/60/90+ hold 1–30, 31–60, and 61+ days. A
     * first-class dataset for reporting (doc 11 consumes it).
     *
     * @return array{current: array{leases: int, outstanding: string}, 30: array{leases: int, outstanding: string}, 60: array{leases: int, outstanding: string}, 90+: array{leases: int, outstanding: string}}
     */
    public function ageingFor(Organization $organization): array
    {
        $leases = Lease::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->where(function ($query): void {
                $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', now()->toDateString());
            })
            ->get();

        $buckets = [
            'current' => ['leases' => 0, 'outstanding' => '0.00'],
            '30' => ['leases' => 0, 'outstanding' => '0.00'],
            '60' => ['leases' => 0, 'outstanding' => '0.00'],
            '90+' => ['leases' => 0, 'outstanding' => '0.00'],
        ];

        foreach ($this->balancesFor($leases) as $balance) {
            $days = $balance['overdue'] ? $balance['days_overdue'] : 0;
            $bucket = $days <= 0 ? 'current' : ($days <= 30 ? '30' : ($days <= 60 ? '60' : '90+'));

            $buckets[$bucket]['leases']++;
            $buckets[$bucket]['outstanding'] = bcadd($buckets[$bucket]['outstanding'], $balance['outstanding'], 2);
        }

        return $buckets;
    }

    /**
     * Ids of overdue leases, optionally restricted to properties (staff
     * see only delegated ones). Drives the leases index overdue filter.
     *
     * @return array<int>
     */
    public function overdueLeaseIds(Organization $organization, ?array $propertyIds = null): array
    {
        $leases = Lease::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->where(function ($query): void {
                $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', now()->toDateString());
            })
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->get();

        return collect($this->balancesFor($leases))
            ->filter(fn (array $balance): bool => $balance['overdue'])
            ->keys()
            ->all();
    }

    /**
     * Arrears ageing keyed by lease currency, optionally restricted to
     * properties (staff see only delegated ones; branch reports narrow
     * further). Unlike balancesFor — which nets every received payment
     * regardless of currency — each bucket nets only same-currency
     * payments, so a USD balance never cancels KES dues.
     *
     * @param  array<int>|null  $propertyIds
     * @return array<string, array{leases: int, by_currency: array<string, string>}>
     */
    public function ageingByCurrency(Organization $organization, ?array $propertyIds = null): array
    {
        $leases = Lease::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->where(function ($query): void {
                $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', now()->toDateString());
            })
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->get();

        $buckets = [
            'current' => ['leases' => 0, 'by_currency' => []],
            '30' => ['leases' => 0, 'by_currency' => []],
            '60' => ['leases' => 0, 'by_currency' => []],
            '90+' => ['leases' => 0, 'by_currency' => []],
        ];

        if ($leases->isEmpty()) {
            return $buckets;
        }

        $paidByLeaseCurrency = Payment::query()
            ->whereIn('lease_id', $leases->modelKeys())
            ->where('status', 'received')
            ->where('type', '!=', 'deposit')
            ->groupBy('lease_id', 'currency')
            ->selectRaw('lease_id, currency, SUM(amount) as total')
            ->get();

        $paidLookup = [];

        foreach ($paidByLeaseCurrency as $row) {
            $paidLookup[$row->lease_id][strtoupper((string) $row->currency)] = number_format((float) $row->total, 2, '.', '');
        }

        foreach ($this->balancesFor($leases) as $leaseId => $balance) {
            /** @var Lease $lease */
            $lease = $balance['lease'];
            $currency = strtoupper((string) ($lease->currency ?? 'KES'));

            $paid = $paidLookup[$leaseId][$currency] ?? '0.00';
            $outstanding = bcsub(bcadd($balance['expected'], $balance['expected_utility'], 2), $paid, 2);

            if (bccomp($outstanding, '0', 2) !== 1) {
                $outstanding = '0.00';
            }

            // Bucket by the oldest unpaid due, not the latest due date: a
            // lease with a due this month can still be a year behind.
            $days = 0;

            if (bccomp($outstanding, '0', 2) === 1 && $balance['overdue']) {
                $firstOverdue = $this->firstOverdueDate($balance['lease']);
                $days = $firstOverdue !== null ? $firstOverdue->diffInDays(now()) : $balance['days_overdue'];
            }

            $bucket = $days <= 0 ? 'current' : ($days <= 30 ? '30' : ($days <= 60 ? '60' : '90+'));

            $buckets[$bucket]['leases']++;
            $buckets[$bucket]['by_currency'][$currency] = bcadd(
                $buckets[$bucket]['by_currency'][$currency] ?? '0.00',
                $outstanding,
                2
            );
        }

        return $buckets;
    }

    /**
     * Rent due by one lease inside a date range, priced at the rent in
     * effect on each due date. Decimal string, 2dp, in lease currency.
     */
    public function rentDueInRange(Lease $lease, CarbonImmutable $from, CarbonImmutable $to): string
    {
        $rates = $this->ratesForLease($lease);
        $total = '0.00';

        foreach ($this->dueDates($lease) as $due) {
            if ($due->toDateString() >= $from->toDateString() && $due->toDateString() <= $to->toDateString()) {
                $total = bcadd($total, $this->rateFor($rates, $due, $lease), 2);
            }
        }

        return $total;
    }

    /**
     * Dated rates per lease, oldest first: one schedule query for the whole
     * batch. Leases without rows (created before rent history existed, or
     * built directly in tests) price every period at their current rent.
     *
     * @param  Collection<int, Lease>  $leases
     * @return array<int, list<array{date: string, amount: string}>>
     */
    private function ratesByLeases(Collection $leases): array
    {
        if ($leases->isEmpty()) {
            return [];
        }

        $rows = LeaseRentChange::query()
            ->whereIn('lease_id', $leases->modelKeys())
            ->orderBy('effective_date')
            ->get(['lease_id', 'effective_date', 'rent_amount']);

        $byLease = [];

        foreach ($rows as $row) {
            $byLease[$row->lease_id][] = [
                'date' => $row->effective_date->toDateString(),
                'amount' => number_format((float) $row->rent_amount, 2, '.', ''),
            ];
        }

        return $byLease;
    }

    /**
     * @return list<array{date: string, amount: string}>
     */
    private function ratesForLease(Lease $lease): array
    {
        if ($lease->id === null) {
            return [];
        }

        return $this->ratesByLeases($lease->newCollection([$lease]))[$lease->id] ?? [];
    }

    /**
     * The rent in effect on a due date: the latest change on or before it,
     * else the lease's current rent (leases without history rows).
     *
     * @param  list<array{date: string, amount: string}>  $rates
     */
    private function rateFor(array $rates, CarbonImmutable $date, Lease $lease): string
    {
        $rate = null;

        foreach ($rates as $row) {
            if ($row['date'] > $date->toDateString()) {
                break;
            }
            $rate = $row['amount'];
        }

        return $rate ?? number_format((float) ($lease->rent_amount ?? 0), 2, '.', '');
    }

    /**
     * Due dates on or before today, oldest first. Monthly (and missing
     * frequency) uses calendar months with the landlord's due day clamped
     * to the month length; other frequencies step whole periods from the
     * start date. A month whose due date predates the lease start is not
     * a period of this lease.
     *
     * @return list<CarbonImmutable>
     */
    private function dueDates(Lease $lease, ?CarbonImmutable $until = null): array
    {
        if ($lease->starts_at === null) {
            return [];
        }

        $today = $until ?? now()->toImmutable()->startOfDay();

        // A lease stops accruing at its end: periods on or past the end
        // date belong to nobody.
        $end = $lease->ends_at !== null
            ? $lease->ends_at->toImmutable()->startOfDay()
            : null;

        if ($end !== null && $end->lessThan($today)) {
            $today = $end;
        }
        $start = $lease->starts_at->toImmutable()->startOfDay();

        if ($start->greaterThan($today)) {
            return [];
        }

        if (($lease->rent_frequency ?? 'monthly') === 'monthly') {
            return $this->monthlyDueDates($lease, $start, $today, $end);
        }

        if ($lease->rent_frequency === 'weekly') {
            return $this->weeklyDueDates($lease, $start, $today, $end);
        }

        if ($lease->rent_frequency === 'yearly') {
            return $this->yearlyDueDates($lease, $start, $today, $end);
        }

        // Daily (and anything unknown): step whole periods from the start —
        // every day is a due date for daily, so there is nothing to snap to.
        $length = $lease->rent_frequency === 'daily' ? 1 : 30;
        $dates = [];
        $periodStart = $start;

        while (! $periodStart->greaterThan($today) && ($end === null || $periodStart->lessThan($end))) {
            $dates[] = $periodStart;
            $periodStart = $periodStart->addDays($length);
        }

        return $dates;
    }

    /**
     * Weekly dues snap to the chosen weekday, falling back to the start
     * weekday when none was picked.
     *
     * @return list<CarbonImmutable>
     */
    private function weeklyDueDates(Lease $lease, CarbonImmutable $start, CarbonImmutable $today, ?CarbonImmutable $end): array
    {
        $cursor = $start;

        if ($lease->rent_due_weekday !== null) {
            $weekday = min(max($lease->rent_due_weekday, 0), 6);
            $cursor = $start->addDays(($weekday - $start->dayOfWeek + 7) % 7);
        }

        $dates = [];

        while (! $cursor->greaterThan($today) && ($end === null || $cursor->lessThan($end))) {
            $dates[] = $cursor;
            $cursor = $cursor->addWeek();
        }

        return $dates;
    }

    /**
     * Yearly dues land on the chosen month and day, clamped to the month
     * length (a Feb 29 lease is due Feb 28 off leap years), defaulting to
     * the start anniversary.
     *
     * @return list<CarbonImmutable>
     */
    private function yearlyDueDates(Lease $lease, CarbonImmutable $start, CarbonImmutable $today, ?CarbonImmutable $end): array
    {
        $month = $lease->rent_due_month !== null ? min(max($lease->rent_due_month, 1), 12) : $start->month;
        $day = $lease->rent_due_day !== null ? min(max($lease->rent_due_day, 1), 31) : $start->day;

        $dates = [];

        for ($year = $start->year; $year <= $today->year + 1; $year++) {
            $due = CarbonImmutable::create($year, $month, 1)->startOfDay();
            $due = $due->setDay(min($day, $due->daysInMonth));

            if ($due->greaterThan($today) || ($end !== null && ! $due->lessThan($end))) {
                break;
            }

            if (! $due->lessThan($start)) {
                $dates[] = $due;
            }
        }

        return $dates;
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function monthlyDueDates(Lease $lease, CarbonImmutable $start, CarbonImmutable $today, ?CarbonImmutable $end): array
    {
        $dates = [];
        $cursor = $start->startOfMonth();
        $last = $today->startOfMonth();

        while (! $cursor->greaterThan($last)) {
            $day = min($lease->dueDay(), $cursor->daysInMonth);
            $due = $cursor->setDay($day);

            if (! $due->greaterThan($today) && ! $due->lessThan($start) && ($end === null || $due->lessThan($end))) {
                $dates[] = $due;
            }

            $cursor = $cursor->addMonthNoOverflow()->startOfMonth();
        }

        return $dates;
    }
}
