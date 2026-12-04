<?php

declare(strict_types=1);

namespace App\Actions\Statements;

use App\Models\Organization;
use App\Models\OwnerStatementSnapshot;
use App\Models\StatementPeriod;
use App\Models\StatementSnapshot;
use App\Models\User;
use App\Services\OwnerStatementPdfStore;
use App\Services\Service;
use App\Services\StatementPeriodService;
use Carbon\CarbonImmutable;

/**
 * Unlock a closed month: drop its frozen statements so later views read
 * live again. The period row and activity log keep the audit trail.
 */
class ReopenStatementPeriod extends Service
{
    public function __construct(private StatementPeriodService $periods) {}

    public function handle(User $actor, Organization $organization, int $year, int $month): StatementPeriod
    {
        $period = $this->periods->periodFor($organization, $year, $month);

        abort_if($period === null || ! $period->isClosed(), 422, 'That month is not closed.');

        abort_if(
            $this->periods->hasClosedAfter($organization->id, $year, $month),
            422,
            'A later month is already closed. Reopen it before reopening this month.',
        );

        return $this->transaction(function () use ($actor, $organization, $year, $month, $period): StatementPeriod {
            StatementSnapshot::query()
                ->where('organization_id', $organization->id)
                ->where('year', $year)
                ->where('month', $month)
                ->delete();

            OwnerStatementSnapshot::query()
                ->where('organization_id', $organization->id)
                ->where('year', $year)
                ->where('month', $month)
                ->delete();

            app(OwnerStatementPdfStore::class)->forgetMonth($organization, $year, $month);

            $period->fill([
                'status' => StatementPeriod::STATUS_REOPENED,
                'reopened_at' => now(),
                'reopened_by' => $actor->id,
            ]);
            $this->save($period);

            activity()
                ->inLog('statements')
                ->performedOn($period)
                ->causedBy($actor)
                ->withProperties(['year' => $year, 'month' => $month])
                ->log('Reopened statements for '.CarbonImmutable::create($year, $month, 1)->translatedFormat('F Y'));

            return $period;
        });
    }
}
