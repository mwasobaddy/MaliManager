<?php

namespace App\Actions\Expenses;

use App\Models\Expense;
use App\Models\User;
use App\Services\Service;

/**
 * Releases a pending expense for payment. Idempotent: a retry or
 * double-click after the release lands back on the same record.
 * Approved and paid rows are final — only pending moves.
 */
class ApproveExpense extends Service
{
    /**
     * @param  array{note?: string|null}  $data
     */
    public function handle(Expense $expense, User $approver, array $data = []): Expense
    {
        if ($expense->status !== 'pending') {
            return $expense;
        }

        return $this->transaction(function () use ($expense, $approver, $data): Expense {
            $expense->forceFill([
                'status' => 'approved',
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'approval_note' => $data['note'] ?? null,
            ]);
            $this->save($expense);

            return $expense->refresh();
        });
    }
}
