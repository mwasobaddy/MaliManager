<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Expense;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\OwnerStatementSnapshot;
use App\Models\Payment;
use App\Models\Property;
use App\Models\StatementSnapshot;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * One property's month for its owner: money collected by type, expenses,
 * net, closing arrears and each tenancy's rent due / paid / outstanding.
 * A closed month reads the lease snapshots instead of live payments.
 */
class OwnerStatementService extends Service
{
    public function __construct(
        private RentArrearsService $arrears,
        private StatementBrandingService $branding,
        private StaffService $staff,
        private StatementPeriodService $periods,
        private OwnerStatementTermsService $terms,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forProperty(Organization $organization, Property $property, int $year, int $month, bool $withPdfBranding = false): array
    {
        $snapshot = OwnerStatementSnapshot::query()
            ->where('property_id', $property->id)
            ->where('year', $year)
            ->where('month', $month)
            ->first();

        if ($snapshot !== null) {
            $payload = $snapshot->payload;
            $payload['frozen'] = true;

            if ($withPdfBranding) {
                $payload['branding'] = $this->branding->forProperty($organization, $property, true);
            }

            return $payload;
        }

        $start = CarbonImmutable::create($year, max(1, min(12, $month)), 1)->startOfMonth();
        $end = $start->endOfMonth();
        $closed = $this->periods->isClosed($organization->id, $year, $month);

        $snapshots = $closed
            ? StatementSnapshot::query()
                ->where('organization_id', $organization->id)
                ->where('year', $year)
                ->where('month', $month)
                ->whereHas('lease', fn ($query) => $query->where('property_id', $property->id))
                ->with(['lease.person', 'lease.unit'])
                ->get()
            : collect();

        $leases = $closed
            ? collect()
            : Lease::query()
                ->where('organization_id', $organization->id)
                ->where('property_id', $property->id)
                ->whereDate('starts_at', '<=', $end->toDateString())
                ->where(function ($query) use ($start): void {
                    $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', $start->toDateString());
                })
                ->with(['person', 'unit'])
                ->orderBy('unit_id')
                ->orderBy('id')
                ->get();

        $payments = $closed || $leases->isEmpty()
            ? collect()
            : Payment::query()
                ->whereIn('lease_id', $leases->modelKeys())
                ->where('status', 'received')
                ->whereIn('type', ['rent', 'utility', 'fee'])
                ->whereBetween('paid_on', [$start->toDateString(), $end->toDateString()])
                ->get(['lease_id', 'type', 'currency', 'amount']);

        $unitIds = $property->units()->pluck('id');

        $expenses = Expense::query()
            ->where('organization_id', $organization->id)
            ->whereBetween('spent_on', [$start->toDateString(), $end->toDateString()])
            ->where(function ($query) use ($property, $unitIds): void {
                $query->where(function ($query) use ($property): void {
                    $query->where('expenseable_type', Property::class)
                        ->where('expenseable_id', $property->id);
                })->when($unitIds->isNotEmpty(), fn ($query) => $query->orWhereIn('unit_id', $unitIds));
            })
            ->get(['currency', 'amount', 'category']);

        $sections = [];

        if ($closed) {
            foreach ($snapshots as $snapshot) {
                $payload = $snapshot->payload;
                $currency = strtoupper((string) ($snapshot->currency ?: ($payload['currency'] ?? 'KES')));
                $section = $this->section($sections, $currency);

                foreach ($payload['payments'] ?? [] as $payment) {
                    $type = strtolower((string) ($payment['type'] ?? 'rent'));

                    if (! in_array($type, ['rent', 'utility', 'fee'], true)) {
                        $type = 'rent';
                    }

                    $section[$type.'_collected'] = bcadd(
                        $section[$type.'_collected'],
                        number_format((float) ($payment['amount'] ?? 0), 2, '.', ''),
                        2,
                    );
                }

                $outstanding = bccomp((string) $snapshot->outstanding, '0', 2) === -1
                    ? '0.00'
                    : (string) $snapshot->outstanding;

                $section['outstanding'] = bcadd($section['outstanding'], $outstanding, 2);
                $section['tenants'][] = [
                    'name' => (string) ($payload['tenant_name'] ?? $snapshot->lease?->person?->full_name ?? 'Tenant'),
                    'unit' => $payload['unit_name'] ?? $snapshot->lease?->unit?->name,
                    'rent_due' => (string) ($payload['rent_due'] ?? $payload['rent'] ?? '0.00'),
                    'paid' => (string) ($payload['paid_total'] ?? '0.00'),
                    'outstanding' => $outstanding,
                ];

                $sections[$currency] = $section;
            }
        } else {
            foreach ($leases as $lease) {
                $currency = strtoupper((string) ($lease->currency ?? 'KES'));
                $section = $this->section($sections, $currency);

                $leasePayments = $payments->where('lease_id', $lease->id);
                $paid = '0.00';

                foreach ($leasePayments as $payment) {
                    $amount = number_format((float) $payment->amount, 2, '.', '');
                    $paid = bcadd($paid, $amount, 2);
                    $section[strtolower((string) $payment->type).'_collected'] = bcadd(
                        $section[strtolower((string) $payment->type).'_collected'],
                        $amount,
                        2,
                    );
                }

                $closing = $this->arrears->balanceAt($lease, $end->endOfDay());
                $outstanding = bccomp($closing['outstanding'], '0', 2) === -1 ? '0.00' : $closing['outstanding'];

                $section['outstanding'] = bcadd($section['outstanding'], $outstanding, 2);
                $section['tenants'][] = [
                    'name' => $lease->person?->full_name ?: 'Tenant #'.$lease->id,
                    'unit' => $lease->unit?->name,
                    'rent_due' => $this->arrears->rentDueInRange($lease, $start, $end),
                    'paid' => $paid,
                    'outstanding' => $outstanding,
                ];

                $sections[$currency] = $section;
            }
        }

        foreach ($expenses as $expense) {
            $currency = strtoupper((string) ($expense->currency ?? 'KES'));
            $section = $this->section($sections, $currency);
            $section['expenses'] = bcadd(
                $section['expenses'],
                number_format((float) $expense->amount, 2, '.', ''),
                2,
            );
            $category = (string) ($expense->category ?? 'other');
            $section['expense_categories'][$category] = bcadd(
                $section['expense_categories'][$category] ?? '0.00',
                number_format((float) $expense->amount, 2, '.', ''),
                2,
            );
            $sections[$currency] = $section;
        }

        $feePercent = $this->terms->feePercent($property);

        foreach ($sections as $currency => $section) {
            $collected = bcadd(bcadd($section['rent_collected'], $section['utility_collected'], 2), $section['fee_collected'], 2);
            $openingBalance = $this->terms->openingBalance($property, $year, $month, $currency);
            $reserve = $this->terms->reserveFor($property, $year, $month, $currency);
            $fees = $this->terms->fees($property, $collected, $year, $month, $currency);
            $section['collected'] = $collected;
            $section['net'] = bcsub($collected, $section['expenses'], 2);
            $section['management_fee_base'] = $fees['base'];
            $section['management_fee_vat'] = $fees['vat'];
            $section['management_fee'] = $fees['total'];
            $section['reserve'] = $reserve['hold'];
            $section['reserve_target'] = $reserve['target'];
            $section['reserve_release'] = $reserve['release'];
            $section['reserve_balance'] = $reserve['balance'];
            $section['opening_balance'] = $openingBalance;
            $section['distribution'] = $this->terms->distribution(
                $collected,
                $section['expenses'],
                $fees['total'],
                $reserve['hold'],
                $reserve['release'],
                $openingBalance,
            );
            $sections[$currency] = $section;
        }

        $totalUnits = $property->units()->count();
        $occupiedUnits = $closed
            ? $snapshots->map(fn (StatementSnapshot $snapshot): ?string => $snapshot->payload['unit_name'] ?? null)->filter()->unique()->count()
            : $leases->pluck('unit_id')->filter()->unique()->count();

        return [
            'property' => $property->only('id', 'name', 'address', 'city'),
            'organization' => $organization->only('id', 'name', 'slug'),
            'month_label' => $start->translatedFormat('F Y'),
            'period' => ['year' => $year, 'month' => (int) $month],
            'branding' => $this->branding->forProperty($organization, $property, $withPdfBranding),
            'management_fee_percent' => $feePercent,
            'frozen' => $closed,
            'occupancy' => [
                'units' => $totalUnits,
                'occupied' => $occupiedUnits,
                'rate' => $totalUnits > 0 ? round($occupiedUnits / $totalUnits * 100, 1) : 0.0,
            ],
            'sections' => array_values($sections),
        ];
    }

    /**
     * All accessible properties for a month, totals only. The full tenant
     * rows are reserved for the single-property statement and PDF.
     *
     * @return array<string, mixed>
     */
    public function forOrganization(User $user, Organization $organization, int $year, int $month): array
    {
        $propertyIds = $user->isOwnerOf($organization)
            ? $organization->properties()->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : array_values(array_map('intval', $this->staff->delegatedPropertyIds($user->membershipFor($organization))));

        $properties = Property::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', $propertyIds)
            ->orderBy('name')
            ->get(['id', 'name', 'address', 'city', 'settings', 'organization_id']);

        $statements = $properties->map(function (Property $property) use ($organization, $year, $month): array {
            $statement = $this->forProperty($organization, $property, $year, $month);
            $statement['sections'] = array_map(
                fn (array $section): array => [
                    ...$section,
                    'tenants' => [],
                ],
                $statement['sections'],
            );

            return $statement;
        })->all();

        $start = CarbonImmutable::create($year, max(1, min(12, $month)), 1);

        return [
            'organization' => $organization->only('id', 'name', 'slug'),
            'period' => [
                'year' => $year,
                'month' => (int) $month,
                'label' => $start->translatedFormat('F Y'),
            ],
            'statements' => $statements,
            'properties' => $properties->map(fn (Property $property): array => [
                'id' => $property->id,
                'name' => $property->name,
            ])->all(),
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $sections
     * @return array<string, mixed>
     */
    private function section(array &$sections, string $currency): array
    {
        if (! isset($sections[$currency])) {
            $sections[$currency] = [
                'currency' => $currency,
                'rent_collected' => '0.00',
                'utility_collected' => '0.00',
                'fee_collected' => '0.00',
                'collected' => '0.00',
                'expenses' => '0.00',
                'net' => '0.00',
                'outstanding' => '0.00',
                'management_fee_base' => '0.00',
                'management_fee_vat' => '0.00',
                'management_fee' => '0.00',
                'reserve' => '0.00',
                'reserve_target' => '0.00',
                'reserve_release' => '0.00',
                'reserve_balance' => '0.00',
                'opening_balance' => '0.00',
                'distribution' => '0.00',
                'expense_categories' => [],
                'tenants' => [],
            ];
        }

        return $sections[$currency];
    }
}
