<?php

namespace App\Actions\Expenses;

use App\Models\RecurringExpense;
use App\Services\Service;

/**
 * Deletes a template. Generated expense rows are independent records
 * and stay on the books.
 */
class DeleteRecurringExpense extends Service
{
    public function handle(RecurringExpense $template): void
    {
        $this->transaction(fn () => $this->delete($template));
    }
}
