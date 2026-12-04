<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DepositRefundStatus;
use App\Enums\SubPermissionKey;
use App\Models\CashHandover;
use App\Models\DepositRefund;
use App\Models\Lease;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use App\Support\PaymentPlanPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Read models for the Simple workspace. The lens changes presentation, not
 * the records: every figure comes from the same leases, payments and units
 * the Pro dashboard uses.
 */
class SimpleWorkspaceService extends Service
{
    public function __construct(private readonly RentArrearsService $arrears) {}

    /**
     * The Simple Home: this month's collection, a unit grid, and the money
     * totals the actor is allowed to see.
     *
     * @return array<string, mixed>
     */
    public function home(
        User $user,
        Organization $organization,
        ?int $year = null,
        ?int $month = null,
        ?int $payLeaseId = null,
        ?int $receiptId = null,
    ): array {
        $period = $this->period($year, $month);
        $propertyIds = $this->propertyIds($user, $organization);
        $leases = $this->activeLeases($propertyIds);
        $balances = $this->arrears->balancesFor($leases);
        $paidThisMonth = $this->paidThisMonth(
            $leases->modelKeys(),
            $period['start'],
            $period['end'],
        );

        $units = Unit::query()
            ->whereIn('property_id', $propertyIds)
            ->with('property:id,name,slug')
            ->orderBy('name')
            ->get()
            ->keyBy('id');

        $leaseByUnit = $leases->keyBy('unit_id');
        $currency = (string) ($organization->settings['currency'] ?? 'KES');
        $showTotals = $user->isOwnerOf($organization)
            || $user->hasSubPermission($organization, SubPermissionKey::PaymentManage);

        $rows = [];
        $expected = '0.00';
        $collected = '0.00';
        $outstanding = '0.00';
        $counts = ['paid' => 0, 'partial' => 0, 'not_paid' => 0, 'vacant' => 0];

        foreach ($units as $unit) {
            /** @var Lease|null $lease */
            $lease = $leaseByUnit->get($unit->id);
            $balance = $lease !== null ? ($balances[$lease->id] ?? null) : null;

            $futureStart = $lease?->starts_at?->gt($period['end']) ?? false;
            $monthly = $lease !== null && ! $futureStart
                ? bcadd($this->monthlyRent($lease), $this->monthlyFixedCharges($lease), 2)
                : '0.00';
            $paid = $lease !== null
                ? (string) ($paidThisMonth->get($lease->id) ?? '0.00')
                : '0.00';
            $owed = $balance['outstanding'] ?? '0.00';

            if ($lease === null || $futureStart) {
                $status = 'vacant';
            } elseif (bccomp($owed, '0', 2) <= 0) {
                $status = 'paid';
            } elseif (bccomp($paid, '0', 2) === 1) {
                $status = 'partial';
            } else {
                $status = 'not_paid';
            }

            $counts[$status]++;
            $expected = bcadd($expected, $monthly, 2);
            $collected = bcadd($collected, $paid, 2);
            $outstanding = bcadd($outstanding, $owed, 2);

            $rows[] = [
                'unit_id' => $unit->id,
                'unit_name' => $unit->name,
                'property_id' => $unit->property?->id,
                'property_name' => $unit->property?->name,
                'property_slug' => $unit->property?->slug,
                'tenant_name' => $lease?->person?->full_name ?: null,
                'tenant_phone' => $lease?->person?->phone,
                'occupant_id' => $lease?->occupant_id,
                'lease_id' => $lease?->id,
                'status' => $status,
                'expected' => $monthly,
                'paid' => $paid,
                'outstanding' => $owed,
                'currency' => (string) ($lease?->currency ?? $currency),
            ];
        }

        $order = ['not_paid' => 0, 'partial' => 1, 'vacant' => 2, 'paid' => 3];
        usort($rows, function (array $a, array $b) use ($order): int {
            $rank = ($order[$a['status']] ?? 9) <=> ($order[$b['status']] ?? 9);

            return $rank !== 0
                ? $rank
                : strcmp(
                    ($a['property_name'] ?? '').' '.($a['unit_name'] ?? ''),
                    ($b['property_name'] ?? '').' '.($b['unit_name'] ?? ''),
                );
        });

        $paymentContext = $payLeaseId !== null
            ? $this->paymentContext($payLeaseId, $propertyIds, $period, $currency)
            : null;
        $receipt = $receiptId !== null
            ? $this->receipt($receiptId, $organization, $propertyIds)
            : null;

        $totalUnits = count($rows);
        $percent = $showTotals && bccomp($expected, '0', 2) === 1
            ? min(100, (int) round((float) bcdiv($collected, $expected, 4) * 100))
            : 0;

        return [
            'organization' => $organization->only('id', 'name', 'slug'),
            'greeting' => Str::before($user->name, ' '),
            'currency' => $currency,
            'period' => [
                'year' => $period['year'],
                'month' => $period['month'],
                'label' => $period['start']->translatedFormat('F Y'),
            ],
            'show_totals' => $showTotals,
            'can_record_payments' => $user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::PaymentRecord),
            'counts' => $counts,
            'total_units' => $totalUnits,
            'summary' => $showTotals ? [
                'expected' => $expected,
                'collected' => $collected,
                'outstanding' => $outstanding,
                'percent' => $percent,
            ] : null,
            'units' => $rows,
            'properties_count' => count($propertyIds),
            'payment_context' => $paymentContext,
            'receipt' => $receipt,
            'charge_units' => $leases->map(fn (Lease $lease): array => [
                'unit_id' => $lease->unit_id,
                'lease_id' => $lease->id,
                'unit_name' => $lease->unit?->name,
                'property_name' => $lease->property?->name,
                'tenant_name' => $lease->person?->full_name ?: 'Tenant #'.$lease->id,
                'rent' => $this->monthlyRent($lease),
                'currency' => (string) ($lease->currency ?? $currency),
            ])->values()->all(),
            'can_manage_charges' => $user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::LeaseManage),
            'can_manage_units' => $user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::UnitCreate),
        ];
    }

    /**
     * The caretaker's day: units they still need to collect from, what
     * they recorded today, and the cash close. Deliberately no portfolio
     * totals; every figure is about this one person's work.
     *
     * @return array<string, mixed>
     */
    public function today(
        User $user,
        Organization $organization,
        ?int $payLeaseId = null,
        ?int $receiptId = null,
    ): array {
        $today = CarbonImmutable::today();
        $propertyIds = $this->propertyIds($user, $organization);
        $leases = $this->activeLeases($propertyIds);
        $balances = $this->arrears->balancesFor($leases);
        $currency = (string) ($organization->settings['currency'] ?? 'KES');

        $collection = $leases
            ->map(function (Lease $lease) use ($balances, $currency): array {
                $balance = $balances[$lease->id] ?? null;

                return [
                    'lease_id' => $lease->id,
                    'unit_name' => $lease->unit?->name,
                    'property_name' => $lease->property?->name,
                    'tenant_name' => $lease->person?->full_name ?: 'Tenant #'.$lease->id,
                    'tenant_phone' => $lease->person?->phone,
                    'outstanding' => $balance['outstanding'] ?? '0.00',
                    'currency' => (string) ($lease->currency ?? $currency),
                ];
            })
            ->filter(fn (array $row): bool => bccomp($row['outstanding'], '0', 2) === 1)
            ->sortBy(fn (array $row): string => ($row['property_name'] ?? '').' '.($row['unit_name'] ?? ''))
            ->values()
            ->all();

        $myPayments = Payment::query()
            ->where('organization_id', $organization->id)
            ->where('created_by', $user->id)
            ->whereDate('paid_on', $today->toDateString())
            ->with(['lease.person:id,first_name,last_name', 'lease.unit:id,name', 'lease.property:id,name'])
            ->orderByDesc('id')
            ->get();

        $recorded = '0.00';
        $cash = '0.00';
        $receivedCount = 0;

        foreach ($myPayments as $payment) {
            if ($payment->status !== 'received') {
                continue;
            }

            $amount = number_format((float) $payment->amount, 2, '.', '');
            $recorded = bcadd($recorded, $amount, 2);
            $receivedCount++;

            if ($payment->method === 'cash') {
                $cash = bcadd($cash, $amount, 2);
            }
        }

        $handover = CashHandover::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->whereDate('handover_date', $today->toDateString())
            ->with('acknowledgedBy:id,name')
            ->first();

        return [
            'organization' => $organization->only('id', 'name', 'slug'),
            'greeting' => Str::before($user->name, ' '),
            'date_label' => $today->translatedFormat('l, j F Y'),
            'currency' => $currency,
            'collection' => $collection,
            'collection_count' => count($collection),
            'summary' => [
                'cash' => $cash,
                'recorded' => $recorded,
                'count' => $receivedCount,
            ],
            'payments' => $myPayments->map(function (Payment $payment) use ($user): array {
                $share = app(DocumentSharing::class)->for($payment, $user);

                return [
                    'id' => $payment->id,
                    'tenant_name' => $payment->lease?->person?->full_name,
                    'unit_name' => $payment->lease?->unit?->name,
                    'property_name' => $payment->lease?->property?->name,
                    'amount' => $payment->amount,
                    'currency' => $payment->currency,
                    'method' => $payment->method,
                    'status' => $payment->status,
                    'reference' => $payment->reference,
                    'recorded_offline_at' => $payment->recorded_offline_at?->toDateTimeString(),
                    'synced_at' => $payment->created_at?->toDateTimeString(),
                    'share_id' => $share->id,
                    'share_url' => app(DocumentSharing::class)->url($share),
                    'pdf_url' => app(DocumentSharing::class)->pdfUrl($share),
                ];
            })->values()->all(),
            'handover' => $handover !== null ? $this->handoverRow($handover) : null,
            'payment_context' => $payLeaseId !== null
                ? $this->paymentContext($payLeaseId, $propertyIds, $this->period(null, null), $currency)
                : null,
            'receipt' => $receiptId !== null
                ? $this->receipt($receiptId, $organization, $propertyIds)
                : null,
            'can_record_payments' => true,
            'can_report_issue' => $user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::MaintenanceCreate),
            'issue_properties' => $this->issueProperties($propertyIds),
        ];
    }

    /**
     * The Simple units page: every unit the actor can see, with the tenant
     * and rent that matter on the phone. Property options feed the add-units
     * sheet; no photos, types or plan furniture ride along.
     *
     * @return array<string, mixed>
     */
    public function units(User $user, Organization $organization): array
    {
        $propertyIds = $this->propertyIds($user, $organization);
        $leases = $this->activeLeases($propertyIds)->keyBy('unit_id');
        $currency = (string) ($organization->settings['currency'] ?? 'KES');

        $units = Unit::query()
            ->whereIn('property_id', $propertyIds)
            ->with('property:id,name,slug')
            ->orderBy('name')
            ->get()
            ->map(function (Unit $unit) use ($leases, $currency): array {
                /** @var Lease|null $lease */
                $lease = $leases->get($unit->id);

                return [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'property_name' => $unit->property?->name,
                    'property_slug' => $unit->property?->slug,
                    'status' => $unit->status,
                    'rent' => $this->monthlyRentFromUnit($unit),
                    'tenant_name' => $lease?->person?->full_name,
                    'lease_id' => $lease?->id,
                    'currency' => (string) ($lease?->currency ?? $currency),
                ];
            })
            ->values()
            ->all();

        $properties = Property::query()
            ->whereIn('id', $propertyIds)
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (Property $property): array => [
                'id' => $property->id,
                'name' => $property->name,
                'slug' => $property->slug,
            ])
            ->all();

        return [
            'organization' => $organization->only('id', 'name', 'slug'),
            'currency' => $currency,
            'units' => $units,
            'properties' => $properties,
            'can_manage_units' => $user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::UnitCreate),
            'can_manage_charges' => $user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::LeaseManage),
        ];
    }

    /**
     * The sheet context for one accessible lease: who is paying, what is
     * still owed, and which month the Home is showing.
     *
     * @param  list<int>  $propertyIds
     * @param  array{year: int, month: int, start: CarbonImmutable, end: CarbonImmutable}  $period
     * @return array<string, mixed>|null
     */
    private function paymentContext(int $leaseId, array $propertyIds, array $period, string $currency): ?array
    {
        if ($propertyIds === []) {
            return null;
        }

        $lease = Lease::query()
            ->whereIn('property_id', $propertyIds)
            ->where('status', 'active')
            ->with([
                'person:id,first_name,last_name,phone',
                'unit:id,name,property_id',
                'property:id,name,slug',
            ])
            ->find($leaseId);

        if ($lease === null) {
            return null;
        }

        $balance = $this->arrears->balanceFor($lease);

        return [
            'lease_id' => $lease->id,
            'tenant_name' => $lease->person?->full_name ?: 'Tenant #'.$lease->id,
            'unit_name' => $lease->unit?->name,
            'property_name' => $lease->property?->name,
            'amount' => bcadd($this->monthlyRent($lease), $this->monthlyFixedCharges($lease), 2),
            'outstanding' => $balance['outstanding'],
            'currency' => (string) ($lease->currency ?? $currency),
            'period_label' => $period['start']->format('F Y'),
            'period_start' => $period['start']->toDateString(),
            'period_end' => $period['end']->toDateString(),
        ];
    }

    /**
     * The receipt returned by the redirect after a Simple payment. Scoped to
     * the same accessible properties, so a foreign id resolves to null and
     * the sheet stays shut.
     *
     * @param  list<int>  $propertyIds
     * @return array<string, mixed>|null
     */
    private function receipt(int $paymentId, Organization $organization, array $propertyIds): ?array
    {
        if ($propertyIds === []) {
            return null;
        }

        $payment = Payment::query()
            ->where('organization_id', $organization->id)
            ->whereHas('lease', fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->with([
                'lease.person:id,first_name,last_name,phone',
                'lease.unit:id,name',
                'lease.property:id,name',
            ])
            ->find($paymentId);

        if ($payment === null || $payment->lease === null) {
            return null;
        }

        return [
            'id' => $payment->id,
            'tenant_name' => $payment->lease->person?->full_name ?: 'Tenant #'.$payment->lease->id,
            'property_name' => $payment->lease->property?->name,
            'unit_name' => $payment->lease->unit?->name,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'paid_on' => $payment->paid_on?->toDateString(),
            'period_start' => $payment->period_start?->toDateString(),
            'period_end' => $payment->period_end?->toDateString(),
            'method' => $payment->method,
            'reference' => $payment->reference,
            'status' => $payment->status,
            'notes' => $payment->notes,
            'receipt_url' => route('tenant.payments.show', $payment),
        ];
    }

    /**
     * Active tenancies across every property the actor can see.
     *
     * @return array<string, mixed>
     */

    /**
     * The Simple money page: this month's receipts and the C2B rows that
     * still need a lease. Owner-only by route; no caretaker totals.
     *
     * @return array<string, mixed>
     */
    public function money(User $user, Organization $organization): array
    {
        $start = CarbonImmutable::now()->startOfMonth();
        $end = CarbonImmutable::now()->endOfMonth();
        $currency = (string) ($organization->settings['currency'] ?? 'KES');

        $payments = Payment::query()
            ->where('organization_id', $organization->id)
            ->with(['lease.person:id,first_name,last_name', 'lease.unit:id,name', 'lease.property:id,name'])
            ->orderByDesc('paid_on')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(function (Payment $payment) use ($user): array {
                $share = app(DocumentSharing::class)->for($payment, $user);

                return [
                    'id' => $payment->id,
                    'tenant_name' => $payment->lease?->person?->full_name,
                    'unit_name' => $payment->lease?->unit?->name,
                    'property_name' => $payment->lease?->property?->name,
                    'amount' => $payment->amount,
                    'currency' => $payment->currency,
                    'paid_on' => $payment->paid_on?->toDateString(),
                    'method' => $payment->method,
                    'status' => $payment->status,
                    'reference' => $payment->reference,
                    'recorded_offline_at' => $payment->recorded_offline_at?->toDateTimeString(),
                    'synced_at' => $payment->created_at?->toDateTimeString(),
                    'share_id' => $share->id,
                    'share_url' => app(DocumentSharing::class)->url($share),
                    'pdf_url' => app(DocumentSharing::class)->pdfUrl($share),
                    'revoke_url' => route('tenant.document-shares.revoke', $share),
                ];
            })
            ->all();

        $received = Payment::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'received')
            ->whereBetween('paid_on', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(amount), 0) as total')
            ->first();

        $unmatched = Payment::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'pending')
            ->whereNotNull('mpesa_receipt')
            ->whereNull('lease_id')
            ->orderByDesc('paid_on')
            ->get()
            ->map(fn (Payment $payment): array => [
                'id' => $payment->id,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'reference' => $payment->mpesa_receipt,
                'paid_on' => $payment->paid_on?->toDateString(),
            ])
            ->all();

        $handovers = CashHandover::query()
            ->where('organization_id', $organization->id)
            ->with(['user:id,name', 'acknowledgedBy:id,name'])
            ->orderByDesc('handover_date')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (CashHandover $handover): array => $this->handoverRow($handover))
            ->all();

        return [
            'organization' => $organization->only('id', 'name', 'slug'),
            'currency' => $currency,
            'month_label' => $start->translatedFormat('F Y'),
            'summary' => [
                'collected' => number_format((float) ($received?->total ?? 0), 2, '.', ''),
                'count' => (int) ($received?->count ?? 0),
            ],
            'unmatched' => [
                'count' => count($unmatched),
                'total' => number_format(array_sum(array_map(fn (array $row): float => (float) $row['amount'], $unmatched)), 2, '.', ''),
                'rows' => $unmatched,
            ],
            'payments' => $payments,
            'handovers' => $handovers,
            'can_acknowledge_handovers' => $user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::PaymentManage),
            'payment_details' => $organization->paymentDetails(),
            'stk_available' => $organization->mpesaSetting?->isConfigured() ?? false,
            'can_setup' => $user->isOwnerOf($organization),
        ];
    }

    public function tenants(
        User $user,
        Organization $organization,
        string $search = '',
        ?int $moveOccupantId = null,
    ): array {
        $propertyIds = $this->propertyIds($user, $organization);
        $leases = $this->activeLeases($propertyIds);
        $balances = $this->arrears->balancesFor($leases);
        $plans = PaymentPlan::query()
            ->whereIn('lease_id', $leases->modelKeys())
            ->where('status', PaymentPlan::STATUS_ACTIVE)
            ->with('installments')
            ->get()
            ->keyBy('lease_id');
        $term = Str::lower(trim($search));
        $currency = (string) ($organization->settings['currency'] ?? 'KES');

        $rows = $leases
            ->filter(function (Lease $lease) use ($term): bool {
                if ($term === '') {
                    return true;
                }

                $haystack = Str::lower(implode(' ', array_filter([
                    $lease->person?->full_name,
                    $lease->person?->phone,
                    $lease->unit?->name,
                    $lease->property?->name,
                ])));

                return str_contains($haystack, $term);
            })
            ->map(function (Lease $lease) use ($balances, $currency): array {
                $balance = $balances[$lease->id] ?? null;

                return [
                    'lease_id' => $lease->id,
                    'occupant_id' => $lease->occupant_id,
                    'name' => $lease->person?->full_name ?: 'Tenant #'.$lease->id,
                    'phone' => $lease->person?->phone,
                    'property_name' => $lease->property?->name,
                    'property_slug' => $lease->property?->slug,
                    'unit_name' => $lease->unit?->name,
                    'outstanding' => $balance['outstanding'] ?? '0.00',
                    'overdue' => (bool) ($balance['overdue'] ?? false),
                    'currency' => (string) ($lease->currency ?? $currency),
                    'payment_plan' => isset($plans[$lease->id])
                        ? PaymentPlanPresenter::summary($plans[$lease->id])
                        : null,
                ];
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->take(200)
            ->all();

        $properties = Property::query()
            ->whereIn('id', $propertyIds)
            ->with([
                'units' => fn ($query) => $query
                    ->where('status', 'vacant')
                    ->orderBy('name')
                    ->select('id', 'property_id', 'name', 'type', 'rent_amount', 'rent_frequency'),
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (Property $property): array => [
                'id' => $property->id,
                'name' => $property->name,
                'slug' => $property->slug,
                'units' => $property->units->map(fn ($unit): array => [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'type' => $unit->type,
                    'rent_amount' => $unit->rent_amount,
                    'rent_frequency' => $unit->rent_frequency,
                ])->all(),
            ])
            ->all();

        return [
            'organization' => $organization->only('id', 'name', 'slug'),
            'currency' => $currency,
            'search' => $search,
            'tenants' => $rows,
            'count' => count($rows),
            'properties' => $properties,
            'can_create_tenant' => $user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::OccupantCreate),
            'can_move_out' => $user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::OccupantEdit),
            'can_manage_plans' => $user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::PaymentManage),
            'move_context' => $moveOccupantId !== null
                ? $this->moveOutContext($moveOccupantId, $propertyIds, $currency, (int) $organization->id)
                : null,
        ];
    }

    /**
     * The move-out sheet's subject: who is leaving, from which house, and
     * what is held or owed. The destructive action itself stays in the
     * existing MoveOutOccupant action; this is only the confirmation view.
     *
     * @param  list<int>  $propertyIds
     * @return array<string, mixed>|null
     */
    private function moveOutContext(int $occupantId, array $propertyIds, string $currency, int $organizationId): ?array
    {
        if ($propertyIds === []) {
            return null;
        }

        $occupant = Occupant::query()
            ->where('organization_id', $organizationId)
            ->whereKey($occupantId)
            ->whereHas('units', fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->with([
                'person:id,first_name,last_name,phone',
                'units' => fn ($query) => $query
                    ->whereIn('property_id', $propertyIds)
                    ->select('units.id', 'units.name', 'units.property_id'),
            ])
            ->first();

        if ($occupant === null) {
            return null;
        }

        $leases = Lease::query()
            ->where('occupant_id', $occupant->id)
            ->whereIn('property_id', $propertyIds)
            ->where('status', 'active')
            ->with('unit:id,name')
            ->get();

        $balance = $this->arrears->balancesFor($leases);
        $openRefunds = DepositRefund::query()
            ->whereIn('lease_id', $leases->modelKeys())
            ->whereIn('status', [
                DepositRefundStatus::Pending->value,
                DepositRefundStatus::AwaitingInspection->value,
                DepositRefundStatus::InReview->value,
                DepositRefundStatus::Approved->value,
            ])
            ->pluck('lease_id')
            ->all();
        $outstanding = '0.00';
        $deposit = '0.00';

        foreach ($leases as $lease) {
            $outstanding = bcadd($outstanding, $balance[$lease->id]['outstanding'] ?? '0.00', 2);
            $deposit = bcadd($deposit, number_format((float) ($lease->deposit ?? 0), 2, '.', ''), 2);
        }

        $leaseRows = $leases->map(fn (Lease $lease): array => [
            'lease_id' => $lease->id,
            'unit_name' => $lease->unit?->name,
            'rent' => $this->monthlyRent($lease),
            'deposit' => number_format((float) ($lease->deposit ?? 0), 2, '.', ''),
            'outstanding' => $balance[$lease->id]['outstanding'] ?? '0.00',
            'refund_filed' => in_array($lease->id, $openRefunds, true),
            'currency' => (string) ($lease->currency ?? $currency),
        ])->values()->all();

        $propertyId = $occupant->units->first()?->property_id ?? $leases->first()?->property_id;
        $propertyModel = $propertyId !== null
            ? Property::query()->whereIn('id', $propertyIds)->find($propertyId)
            : null;

        return [
            'occupant_id' => $occupant->id,
            'name' => $occupant->person?->full_name ?: 'Tenant #'.$occupant->id,
            'property_name' => $propertyModel?->name,
            'property_slug' => $propertyModel?->slug,
            'unit_names' => $occupant->units->pluck('name')->all(),
            'deposit' => $deposit,
            'outstanding' => $outstanding,
            'leases' => $leaseRows,
            'currency' => $leases->first()?->currency ?? $currency,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function handoverRow(CashHandover $handover): array
    {
        return [
            'id' => $handover->id,
            'date' => $handover->handover_date?->toDateString(),
            'caretaker' => $handover->user?->name,
            'expected_total' => $handover->expected_total,
            'recorded_total' => $handover->recorded_total,
            'offline_cash_total' => $handover->offline_cash_total,
            'offline_recorded_total' => $handover->offline_recorded_total,
            'offline_payment_count' => $handover->offline_payment_count,
            'counted_total' => $handover->counted_total,
            'discrepancy' => $handover->discrepancy,
            'payment_count' => $handover->payment_count,
            'note' => $handover->note,
            'status' => $handover->status,
            'acknowledged' => $handover->isAcknowledged(),
            'acknowledged_by' => $handover->acknowledgedBy?->name,
            'acknowledged_at' => $handover->acknowledged_at?->toDateTimeString(),
        ];
    }

    /**
     * @param  list<int>  $propertyIds
     * @return list<array<string, mixed>>
     */
    private function issueProperties(array $propertyIds): array
    {
        if ($propertyIds === []) {
            return [];
        }

        return Property::query()
            ->whereIn('id', $propertyIds)
            ->with(['units' => fn ($query) => $query
                ->orderBy('name')
                ->select('id', 'property_id', 'name')])
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (Property $property): array => [
                'id' => $property->id,
                'name' => $property->name,
                'slug' => $property->slug,
                'units' => $property->units->map(fn (Unit $unit): array => [
                    'id' => $unit->id,
                    'name' => $unit->name,
                ])->all(),
            ])
            ->all();
    }

    /**
     * @return array{year: int, month: int, start: CarbonImmutable, end: CarbonImmutable}
     */
    private function period(?int $year, ?int $month): array
    {
        $now = CarbonImmutable::now();
        $year = $year ?? (int) $now->year;
        $month = max(1, min(12, $month ?? (int) $now->month));
        $start = CarbonImmutable::create($year, $month, 1)->startOfMonth();

        return [
            'year' => $year,
            'month' => $month,
            'start' => $start,
            'end' => $start->endOfMonth(),
        ];
    }

    /**
     * Property ids the actor may see: all for owners, delegated (direct or
     * branch) for staff.
     *
     * @return list<int>
     */
    private function propertyIds(User $user, Organization $organization): array
    {
        if ($user->isOwnerOf($organization)) {
            return $organization->properties()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        return array_values(array_map(
            'intval',
            app(StaffService::class)->delegatedPropertyIds($user->membershipFor($organization)),
        ));
    }

    /**
     * @param  list<int>  $propertyIds
     * @return EloquentCollection<int, Lease>
     */
    private function activeLeases(array $propertyIds): EloquentCollection
    {
        if ($propertyIds === []) {
            return new EloquentCollection;
        }

        return Lease::query()
            ->whereIn('property_id', $propertyIds)
            ->where('status', 'active')
            ->where(function ($query): void {
                $query->whereNull('ends_at')
                    ->orWhereDate('ends_at', '>=', now()->toDateString());
            })
            ->with([
                'person:id,first_name,last_name,phone',
                'unit:id,name,property_id',
                'property:id,name,slug',
            ])
            ->get();
    }

    /**
     * @param  list<int>  $leaseIds
     * @return Collection<int|string, mixed>
     */
    private function paidThisMonth(array $leaseIds, CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        if ($leaseIds === []) {
            return collect();
        }

        return Payment::query()
            ->whereIn('lease_id', $leaseIds)
            ->where('status', 'received')
            ->where('type', '!=', 'deposit')
            ->whereBetween('paid_on', [$start->toDateString(), $end->toDateString()])
            ->groupBy('lease_id')
            ->selectRaw('lease_id, SUM(amount) as total')
            ->pluck('total', 'lease_id');
    }

    /**
     * Fixed monthly extras (water, garbage, security) on a lease. One-time
     * extras are not monthly, so they stay out of the expected figure.
     */
    private function monthlyFixedCharges(Lease $lease): string
    {
        $currency = strtoupper((string) ($lease->currency ?? 'KES'));
        $total = '0.00';

        foreach ($lease->additionalCharges as $extra) {
            if (! $extra->is_active || $extra->kind !== 'fixed' || strtoupper((string) $extra->currency) !== $currency) {
                continue;
            }

            $total = bcadd($total, number_format((float) $extra->amount, 2, '.', ''), 2);
        }

        return $total;
    }

    private function monthlyRentFromUnit(Unit $unit): string
    {
        $amount = number_format((float) ($unit->rent_amount ?? 0), 2, '.', '');

        return match ($unit->rent_frequency ?? 'monthly') {
            'daily' => bcmul($amount, '30', 2),
            'weekly' => bcdiv(bcmul($amount, '52', 2), '12', 2),
            'yearly' => bcdiv($amount, '12', 2),
            default => $amount,
        };
    }

    private function monthlyRent(Lease $lease): string
    {
        $amount = number_format((float) ($lease->rent_amount ?? 0), 2, '.', '');

        return match ($lease->rent_frequency ?? 'monthly') {
            'daily' => bcmul($amount, '30', 2),
            'weekly' => bcdiv(bcmul($amount, '52', 2), '12', 2),
            'yearly' => bcdiv($amount, '12', 2),
            default => $amount,
        };
    }
}
