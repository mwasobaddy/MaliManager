<?php

namespace App\Actions\Expenses;

use App\Models\Expense;
use App\Models\RecurringExpense;
use App\Services\Service;
use Carbon\CarbonImmutable;

/**
 * Posts this month's rows for every due template. A template is due when
 * today has reached its day-of-month and nothing was generated yet this
 * calendar month — at most one row per template per month, so retries
 * and overlapping runs resolve to the same records. Generated rows land
 * approved: creating the template was the authorization.
 *
 * @return array{generated: int, skipped: int}
 */
class GenerateRecurringExpenses extends Service
{
    public function handle(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now()->startOfDay();
        $monthStart = $today->startOfMonth()->toDateString();

        $due = RecurringExpense::query()
            ->where('is_active', true)
            ->whereDate('created_at', '<=', $today->toDateString())
            ->where(function ($query) use ($monthStart): void {
                $query->whereNull('last_generated_on')
                    ->orWhereDate('last_generated_on', '<', $monthStart);
            })
            ->get();

        $generated = 0;
        $skipped = 0;

        foreach ($due as $template) {
            if ((int) $today->format('j') < $template->day_of_month) {
                $skipped++;

                continue;
            }

            // An asset deleted since is not an error: the template simply
            // has nothing to post against any more.
            if ($template->expenseable === null) {
                $skipped++;

                continue;
            }

            $this->transaction(function () use ($template, $today, $monthStart, &$generated): void {
                $fresh = $template->fresh();

                if ($fresh === null || ! $fresh->is_active || ($fresh->last_generated_on !== null && $fresh->last_generated_on->toDateString() >= $monthStart)) {
                    return;
                }

                $spentOn = $today->day(min($fresh->day_of_month, $today->daysInMonth))->toDateString();

                $expense = new Expense([
                    'tenant_id' => $fresh->organization?->tenant_id,
                    'organization_id' => $fresh->organization_id,
                    'category' => $fresh->category,
                    'amount' => $fresh->amount,
                    'currency' => $fresh->currency,
                    'spent_on' => $spentOn,
                    'notes' => $fresh->notes,
                    'status' => 'approved',
                    'approved_by' => $fresh->created_by,
                    'approved_at' => now(),
                    'created_by' => $fresh->created_by,
                ]);
                $expense->expenseable()->associate($fresh->expenseable);
                $expense->unit_id = $fresh->unit_id;
                $this->save($expense);

                $fresh->forceFill(['last_generated_on' => $today->toDateString()]);
                $this->save($fresh);
                $generated++;
            });
        }

        return ['generated' => $generated, 'skipped' => $skipped];
    }
}
