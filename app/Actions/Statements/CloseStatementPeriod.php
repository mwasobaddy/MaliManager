<?php

declare(strict_types=1);

namespace App\Actions\Statements;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\OwnerStatementSnapshot;
use App\Models\StatementPeriod;
use App\Models\StatementSnapshot;
use App\Models\User;
use App\Services\OwnerStatementPdfStore;
use App\Services\OwnerStatementService;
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
        private OwnerStatementService $ownerStatements,
    ) {}

    /**
     * @return array{period: StatementPeriod, snapshots: int, owner_statements: int}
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

            $ownerStatements = 0;

            foreach ($organization->properties()->get() as $property) {
                OwnerStatementSnapshot::query()->updateOrCreate(
                    [
                        'property_id' => $property->id,
                        'year' => $year,
                        'month' => $month,
                    ],
                    [
                        'organization_id' => $organization->id,
                        'payload' => $this->ownerStatements->forProperty($organization, $property, $year, $month),
                    ],
                );

                $ownerStatements++;
            }

            app(OwnerStatementPdfStore::class)->forgetMonth($organization, $year, $month);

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

            return ['period' => $period, 'snapshots' => $count, 'owner_statements' => $ownerStatements];
        });
    }

    /**
     * Close every open month in an inclusive range, oldest first. Later
     * closed months are refused upfront so no half-applied range can
     * invalidate an existing snapshot.
     *
     * @return array{months: int, snapshots: int, skipped: list<string>}
     */
    public function handleRange(
        User $actor,
        Organization $organization,
        int $fromYear,
        int $fromMonth,
        int $toYear,
        int $toMonth,
    ): array {
        $from = CarbonImmutable::create($fromYear, max(1, min(12, $fromMonth)), 1)->startOfMonth();
        $to = CarbonImmutable::create($toYear, max(1, min(12, $toMonth)), 1)->startOfMonth();

        abort_if($from->greaterThan($to), 422, 'The start month must be before the end month.');
        abort_if(
            $this->periods->hasClosedAfter($organization->id, $to->year, $to->month),
            422,
            'A later month is already closed. Reopen it before closing this range.',
        );
        abort_if(
            ! $this->periods->monthHasEnded($to->year, $to->month),
            422,
            'The end month has not ended yet.',
        );

        $months = [];
        $cursor = $from;

        while ($cursor->lessThanOrEqualTo($to)) {
            $months[] = [$cursor->year, $cursor->month];
            $cursor = $cursor->addMonthNoOverflow();
        }

        abort_if(count($months) > 36, 422, 'Close at most 36 months at a time.');

        return $this->transaction(function () use ($actor, $organization, $months): array {
            $closed = 0;
            $snapshots = 0;
            $skipped = [];

            foreach ($months as [$year, $month]) {
                if ($this->periods->isClosed($organization->id, $year, $month)) {
                    $skipped[] = CarbonImmutable::create($year, $month, 1)->translatedFormat('F Y');

                    continue;
                }

                $result = $this->handle($actor, $organization, $year, $month);
                $closed++;
                $snapshots += $result['snapshots'];
            }

            return ['months' => $closed, 'snapshots' => $snapshots, 'skipped' => $skipped];
        });
    }
}
