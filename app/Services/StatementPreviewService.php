<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Server-side check before a month is closed: the totals that will be
 * frozen plus the conditions that make a close unsafe or surprising.
 */
class StatementPreviewService extends Service
{
    public function __construct(
        private TenantStatementService $statements,
        private StatementPeriodService $periods,
    ) {}

    /**
     * @return array{tenants: int, charges: string, paid: string, arrears: string, warnings: list<string>}
     */
    public function forOrganization(User $user, Organization $organization, int $year, int $month): array
    {
        $payload = $this->statements->forOrganization($user, $organization, $year, $month);
        $arrears = '0.00';

        foreach ($payload['statements'] as $statement) {
            $arrears = bcadd($arrears, (string) ($statement['closing_balance'] ?? '0.00'), 2);
        }

        $start = CarbonImmutable::create($year, max(1, min(12, $month)), 1)->startOfMonth();
        $end = $start->endOfMonth();
        $warnings = [];

        if (! $this->periods->monthHasEnded($year, $month)) {
            $warnings[] = 'This month has not ended yet.';
        }

        if ($this->periods->isClosed($organization->id, $year, $month)) {
            $warnings[] = 'This month is already closed.';
        }

        if ($this->periods->hasClosedAfter($organization->id, $year, $month)) {
            $warnings[] = 'A later month is already closed.';
        }

        if ($payload['totals']['count'] === 0) {
            $warnings[] = 'No active tenancies were found for this month.';
        }

        $pending = Payment::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'pending')
            ->whereBetween('paid_on', [$start->toDateString(), $end->toDateString()])
            ->count();

        if ($pending > 0) {
            $warnings[] = $pending.' pending payment'.($pending === 1 ? ' is' : 's are').' not counted.';
        }

        return [
            'tenants' => $payload['totals']['count'],
            'charges' => $payload['totals']['charges'],
            'paid' => $payload['totals']['paid'],
            'arrears' => $arrears,
            'warnings' => $warnings,
        ];
    }
}
