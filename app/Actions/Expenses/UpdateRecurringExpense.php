<?php

namespace App\Actions\Expenses;

use App\Models\RecurringExpense;
use App\Models\User;
use App\Services\ExpenseService;
use App\Services\Service;

/**
 * Edits a template or pauses it. Pausing stops future rows; generated
 * history is untouched. Retargeting reuses the expense resolver so a
 * template can never drift onto another organization's asset.
 */
class UpdateRecurringExpense extends Service
{
    public function handle(User $actor, RecurringExpense $template, array $data): RecurringExpense
    {
        return $this->transaction(function () use ($actor, $template, $data): RecurringExpense {
            if (isset($data['expenseable_type'], $data['expenseable_id'])) {
                ['asset' => $asset, 'unitId' => $unitId] = app(ExpenseService::class)->resolveTarget(
                    $actor, $data + ['organization_id' => $template->organization_id]
                );
                $template->expenseable()->associate($asset);
                $template->unit_id = $unitId;
            }

            $template->fill([
                'name' => $data['name'] ?? $template->name,
                'category' => $data['category'] ?? $template->category,
                'amount' => $data['amount'] ?? $template->amount,
                'currency' => $data['currency'] ?? $template->currency,
                'notes' => $data['notes'] ?? $template->notes,
                'day_of_month' => isset($data['day_of_month'])
                    ? min(28, max(1, (int) $data['day_of_month']))
                    : $template->day_of_month,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $template->is_active,
            ]);
            $this->save($template);

            return $template->refresh();
        });
    }
}
