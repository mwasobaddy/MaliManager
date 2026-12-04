<?php

namespace App\Services;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Models\StatementSnapshot;
use App\Models\User;
use App\Support\PaymentPlanPresenter;
use Carbon\CarbonImmutable;

/**
 * A month's statement for one tenancy: the rent and extras charged, the
 * payments received, the balance now and any plan progress.
 */
class TenantStatementService extends Service
{
    public function __construct(
        private RentArrearsService $arrears,
        private StaffService $staff,
        private StatementBrandingService $branding,
        private StatementPeriodService $periods,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forLease(Lease $lease, int $year, int $month, bool $withPdfBranding = false): array
    {
        $lease->loadMissing(['person', 'unit', 'property', 'organization']);

        // A closed month renders the statement exactly as it was frozen.
        $snapshot = $this->periods->snapshotFor($lease, $year, $month);

        if ($snapshot !== null) {
            $payload = $snapshot->payload;
            $payload['frozen'] = true;

            if ($withPdfBranding && $lease->organization !== null) {
                $payload['branding'] = $this->branding->forProperty($lease->organization, $lease->property, true);
            }

            return $payload;
        }

        $start = CarbonImmutable::create($year, max(1, min(12, $month)), 1)->startOfMonth();
        $end = $start->endOfMonth();
        $currency = (string) ($lease->currency ?? 'KES');

        $inSpan = ($lease->starts_at === null || $lease->starts_at->toImmutable()->startOfDay()->lessThanOrEqualTo($end))
            && ($lease->ends_at === null || $lease->ends_at->toImmutable()->startOfDay()->greaterThanOrEqualTo($start));

        $rent = $inSpan ? $this->monthlyRent($lease) : '0.00';
        $fixed = '0.00';
        $oneTime = [];
        $charges = '0.00';

        foreach ($lease->additionalCharges as $extra) {
            if (! $extra->is_active || strtoupper((string) $extra->currency) !== strtoupper($currency)) {
                continue;
            }

            if ($extra->created_at !== null && $extra->created_at->greaterThan($end)) {
                continue;
            }

            if ($extra->kind === 'fixed') {
                if ($inSpan) {
                    $fixed = bcadd($fixed, number_format((float) $extra->amount, 2, '.', ''), 2);
                }

                continue;
            }

            if ($extra->created_at !== null
                && $extra->created_at->betweenIncluded($start, $end)) {
                $amount = number_format((float) $extra->amount, 2, '.', '');
                $oneTime[] = [
                    'name' => $extra->name,
                    'amount' => $amount,
                    'date' => $extra->created_at->toDateString(),
                ];
                $charges = bcadd($charges, $amount, 2);
            }
        }

        $charges = bcadd($charges, bcadd($rent, $fixed, 2), 2);

        $payments = Payment::query()
            ->where('lease_id', $lease->id)
            ->where('status', 'received')
            ->where('type', '!=', 'deposit')
            ->whereBetween('paid_on', [$start->toDateString(), $end->toDateString()])
            ->orderBy('paid_on')
            ->orderBy('id')
            ->get(['amount', 'currency', 'paid_on', 'method', 'reference', 'type'])
            ->map(fn (Payment $payment): array => [
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'paid_on' => $payment->paid_on?->toDateString(),
                'method' => $payment->method,
                'reference' => $payment->reference,
                'type' => $payment->type,
            ])
            ->all();

        $paid = '0.00';
        foreach ($payments as $payment) {
            $paid = bcadd($paid, number_format((float) $payment['amount'], 2, '.', ''), 2);
        }

        $balance = $this->arrears->balanceFor($lease);
        $outstanding = (string) $balance['outstanding'];
        $credit = bccomp($outstanding, '0', 2) === -1 ? bcmul($outstanding, '-1', 2) : '0.00';
        $balanceNow = bccomp($outstanding, '0', 2) === -1 ? '0.00' : $outstanding;
        $opening = $this->periods->opening($lease, $year, $month);
        $closing = $this->arrears->balanceAt($lease, $end->endOfDay());
        $allocation = $this->arrears->allocationFor($lease, $end->endOfDay());
        $plan = PaymentPlan::query()
            ->where('lease_id', $lease->id)
            ->whereIn('status', [PaymentPlan::STATUS_ACTIVE, PaymentPlan::STATUS_COMPLETED])
            ->latest('id')
            ->with('installments')
            ->first();

        $organization = $lease->organization;

        return [
            'lease_id' => $lease->id,
            'branding' => $organization !== null
                ? $this->branding->forProperty($organization, $lease->property, $withPdfBranding)
                : null,
            'tenant_name' => $lease->person?->full_name ?: 'Tenant #'.$lease->id,
            'property_id' => $lease->property_id,
            'property_name' => $lease->property?->name,
            'unit_name' => $lease->unit?->name,
            'month_label' => $start->translatedFormat('F Y'),
            'period' => ['year' => $year, 'month' => (int) $month],
            'currency' => $currency,
            'rent' => $rent,
            'fixed_charges' => $fixed,
            'one_time_charges' => $oneTime,
            'charges_total' => $charges,
            'rent_due' => $this->arrears->rentDueInRange($lease, $start, $end),
            'payments' => $payments,
            'paid_total' => $paid,
            'balance_now' => $balanceNow,
            'credit' => $credit,
            'opening_balance' => $opening['outstanding'],
            'opening_credit' => $opening['advance'],
            'opening_frozen' => $opening['from_snapshot'],
            'closing_balance' => $closing['outstanding'],
            'closing_credit' => $closing['advance'],
            'frozen' => false,
            'periods' => $allocation['periods'],
            'plan' => $plan !== null ? PaymentPlanPresenter::summary($plan) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forOrganization(User $user, Organization $organization, int $year, int $month): array
    {
        $propertyIds = $user->isOwnerOf($organization)
            ? $organization->properties()->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : array_values(array_map('intval', $this->staff->delegatedPropertyIds($user->membershipFor($organization))));

        $snapshotLeaseIds = StatementSnapshot::query()
            ->where('organization_id', $organization->id)
            ->where('year', $year)
            ->where('month', $month)
            ->pluck('lease_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $leases = $propertyIds === []
            ? collect()
            : Lease::query()
                ->whereIn('property_id', $propertyIds)
                ->where(function ($query) use ($snapshotLeaseIds): void {
                    $query->where('status', 'active');

                    if ($snapshotLeaseIds !== []) {
                        $query->orWhereIn('id', $snapshotLeaseIds);
                    }
                })
                ->with(['person', 'unit', 'property', 'additionalCharges', 'organization'])
                ->orderBy('property_id')
                ->orderBy('unit_id')
                ->get();

        $statements = $leases
            ->map(fn (Lease $lease): array => $this->forLease($lease, $year, $month))
            ->all();

        $charges = '0.00';
        $paid = '0.00';

        foreach ($statements as $statement) {
            $charges = bcadd($charges, (string) $statement['charges_total'], 2);
            $paid = bcadd($paid, (string) $statement['paid_total'], 2);
        }

        return [
            'organization' => $organization->only('id', 'name', 'slug'),
            'currency' => (string) ($organization->settings['currency'] ?? 'KES'),
            'period' => [
                'year' => $year,
                'month' => (int) $month,
                'label' => CarbonImmutable::create($year, $month, 1)->translatedFormat('F Y'),
            ],
            'statements' => $statements,
            'totals' => [
                'charges' => $charges,
                'paid' => $paid,
                'count' => count($statements),
            ],
        ];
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
