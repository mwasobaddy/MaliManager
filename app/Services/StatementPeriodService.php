<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\StatementPeriod;
use App\Models\StatementSnapshot;
use Carbon\CarbonImmutable;

/**
 * Read side of month-end close: which months are locked, the frozen
 * snapshot for a lease, and the opening balance a later month inherits.
 * The write side lives in the close/reopen actions.
 */
class StatementPeriodService extends Service
{
    public function __construct(private RentArrearsService $arrears) {}

    public function periodFor(Organization $organization, int $year, int $month): ?StatementPeriod
    {
        return StatementPeriod::query()
            ->where('organization_id', $organization->id)
            ->where('year', $year)
            ->where('month', $month)
            ->first();
    }

    public function isClosed(int $organizationId, int $year, int $month): bool
    {
        return StatementPeriod::query()
            ->where('organization_id', $organizationId)
            ->where('year', $year)
            ->where('month', $month)
            ->where('status', StatementPeriod::STATUS_CLOSED)
            ->exists();
    }

    public function isClosedForDate(int $organizationId, string|\DateTimeInterface|null $date): bool
    {
        if ($date === null || $date === '') {
            return false;
        }

        $parsed = CarbonImmutable::parse($date);

        return $this->isClosed($organizationId, $parsed->year, $parsed->month);
    }

    public function monthHasEnded(int $year, int $month): bool
    {
        return ! CarbonImmutable::create($year, max(1, min(12, $month)), 1)
            ->endOfMonth()
            ->addDay()
            ->startOfDay()
            ->isFuture();
    }

    public function snapshotFor(Lease $lease, int $year, int $month): ?StatementSnapshot
    {
        return StatementSnapshot::query()
            ->where('lease_id', $lease->id)
            ->where('year', $year)
            ->where('month', $month)
            ->first();
    }

    /**
     * Opening balance for a month: the previous closed snapshot when there
     * is one, otherwise the live balance on the day before the month.
     *
     * @return array{outstanding: string, advance: string, from_snapshot: bool}
     */
    public function opening(Lease $lease, int $year, int $month): array
    {
        $start = CarbonImmutable::create($year, max(1, min(12, $month)), 1)->startOfMonth();
        $previous = $start->subMonthNoOverflow();

        $snapshot = StatementSnapshot::query()
            ->where('lease_id', $lease->id)
            ->where('year', $previous->year)
            ->where('month', $previous->month)
            ->first();

        if ($snapshot instanceof StatementSnapshot) {
            return [
                'outstanding' => (string) $snapshot->outstanding,
                'advance' => (string) $snapshot->advance,
                'from_snapshot' => true,
            ];
        }

        $balance = $this->arrears->balanceAt($lease, $start->subDay()->endOfDay());

        return [
            'outstanding' => bccomp($balance['outstanding'], '0', 2) === -1 ? '0.00' : $balance['outstanding'],
            'advance' => $balance['advance'],
            'from_snapshot' => false,
        ];
    }

    /**
     * A closed month after the given one blocks close/reopen of this month:
     * its opening balance was frozen against this month's figures.
     */
    public function hasClosedAfter(int $organizationId, int $year, int $month): bool
    {
        return StatementPeriod::query()
            ->where('organization_id', $organizationId)
            ->where('status', StatementPeriod::STATUS_CLOSED)
            ->where(function ($query) use ($year, $month): void {
                $query->where('year', '>', $year)
                    ->orWhere(function ($query) use ($year, $month): void {
                        $query->where('year', $year)->where('month', '>', $month);
                    });
            })
            ->exists();
    }

    /**
     * Refuse a payment write that would change a closed month. Reopening is
     * the deliberate escape hatch, so the message names it.
     */
    public function assertDateIsOpen(int $organizationId, string|\DateTimeInterface|null $date): void
    {
        if (! $this->isClosedForDate($organizationId, $date)) {
            return;
        }

        $parsed = CarbonImmutable::parse($date);

        abort(422, 'That payment falls in '.$parsed->translatedFormat('F Y').', which is closed. Reopen the month before changing it.');
    }
}
