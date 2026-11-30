<?php

namespace App\Actions\Expenses;

use App\Models\Expense;
use App\Models\User;
use App\Services\Service;

/**
 * Marks an approved expense as paid — money out the door. Only approved
 * moves: paying a pending expense would skip the release, and re-paying
 * a paid one would double-count the spend.
 */
class MarkExpensePaid extends Service
{
    public function handle(Expense $expense, User $payer): Expense
    {
        abort_unless($expense->status === 'approved', 422, 'Only an approved expense can be marked paid.');

        return $this->transaction(function () use ($expense): Expense {
            $expense->forceFill(['status' => 'paid', 'paid_at' => now()]);
            $this->save($expense);

            return $expense->refresh();
        });
    }
}
