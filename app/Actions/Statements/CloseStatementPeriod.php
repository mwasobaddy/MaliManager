<?php

declare(strict_types=1);

namespace App\Actions\Statements;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\StatementPeriod;
use App\Models\StatementSnapshot;
use App\Models\User;
use App\Services\RentArrearsService;
use App\Services\Service;
use App\Services\StatementPeriodService;
use App\Services\TenantStatementService;
use Carbon\CarbonImmutable;

/**
 * Freeze one organization month: one snapshot per lease active during it,
 * with the full statement payload and the closing balance. Later months
 * inherit the snapshot as their opening balance.
 */
class CloseStatementPeriod extends Service
{
    public function __construct(
        private TenantStatementService $statements,
        private RentArrearsService $arrears,
        private StatementPeriodService $periods,
    ) {}

    /**
     * @return array{period: StatementPeriod, snapshots: int}
     */
    public function handle(User $actor, Organization $organization, int $year, int $month): array
    {
        $start = CarbonImmutable::create($year, max(1, min(12, $month)), 1)->startOfMonth();
        $end = $start->endOfMonth();

        abort_if($end->addDay()->startOfDay()->isFuture(), 422, 'That month has not ended yet.');

        $period = $this->periods->periodFor($organization, $year, $month);

        abort_if($period?->isClosed() === true, 422, 'That month is already closed.');

        abort_if(
            $this->periods->hasClosedAfter($organization->id, $year, $month),
            422,
            'A later month is already closed. Reopen it before closing this month.',
        );

        return $this->transaction(function () use ($actor, $organization, $year, $month, $start, $end): array {
            $leases = Lease::query()
                ->where('organization_id', $organization->id)
                ->whereDate('starts_at', '<=', $end->toDateString())
                ->where(function ($query) use ($start): void {
                    $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', $start->toDateString());
                })
                ->with(['person', 'unit', 'property', 'organization'])
                ->get();

            $count = 0;

            foreach ($leases as $lease) {
                $payload = $this->statements->forLease($lease, $year, $month);
                $balance = $this->arrears->balanceAt($lease, $end->endOfDay());

                StatementSnapshot::query()->updateOrCreate(
                    [
                        'lease_id' => $lease->id,
                        'year' => $year,
                        'month' => $month,
                    ],
                    [
                        'organization_id' => $organization->id,
                        'currency' => (string) ($lease->currency ?? 'KES'),
                        'expected' => $balance['expected'],
                        'paid' => $balance['paid'],
                        'outstanding' => $balance['outstanding'],
                        'advance' => $balance['advance'],
                        'payload' => $payload,
                    ],
                );

                $count++;
            }

            $period = StatementPeriod::query()->updateOrCreate(
                [
                    'organization_id' => $organization->id,
                    'year' => $year,
                    'month' => $month,
                ],
                [
                    'status' => StatementPeriod::STATUS_CLOSED,
                    'closed_at' => now(),
                    'closed_by' => $actor->id,
                    'reopened_at' => null,
                    'reopened_by' => null,
                ],
            );

            activity()
                ->inLog('statements')
                ->performedOn($period)
                ->causedBy($actor)
                ->withProperties(['year' => $year, 'month' => $month, 'snapshots' => $count])
                ->log('Closed statements for '.$start->translatedFormat('F Y'));

            return ['period' => $period, 'snapshots' => $count];
        });
    }
}
