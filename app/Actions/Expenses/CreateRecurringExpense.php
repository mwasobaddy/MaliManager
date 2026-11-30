<?php

namespace App\Actions\Expenses;

use App\Models\Organization;
use App\Models\RecurringExpense;
use App\Models\User;
use App\Services\ExpenseService;
use App\Services\Service;

/**
 * Stores a monthly cost template. The template itself is the
 * authorization: generated rows land approved, so creation stays behind
 * expense.manage and generation needs no further gate.
 */
class CreateRecurringExpense extends Service
{
    public function handle(User $actor, Organization $organization, array $data): RecurringExpense
    {
        return $this->transaction(function () use ($actor, $organization, $data): RecurringExpense {
            ['asset' => $asset, 'unitId' => $unitId] = app(ExpenseService::class)->resolveTarget(
                $actor, $data + ['organization_id' => $organization->id]
            );

            $template = new RecurringExpense([
                'organization_id' => $organization->id,
                'name' => $data['name'],
                'category' => $data['category'],
                'amount' => $data['amount'],
                'currency' => $data['currency'] ?? 'KES',
                'notes' => $data['notes'] ?? null,
                'day_of_month' => min(28, max(1, (int) ($data['day_of_month'] ?? 1))),
                'is_active' => true,
                'created_by' => $actor->id,
            ]);

            $template->expenseable()->associate($asset);
            $template->unit_id = $unitId;
            $this->save($template);

            return $template->refresh();
        });
    }
}
