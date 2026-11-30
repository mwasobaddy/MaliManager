<?php

namespace App\Console\Commands;

use App\Actions\Expenses\GenerateRecurringExpenses;
use Illuminate\Console\Command;

/**
 * Daily posting of due recurring expenses. At most one row per template
 * per calendar month, so the job is safe to rerun after an outage.
 */
class GenerateRecurringExpensesCommand extends Command
{
    protected $signature = 'expense:generate-recurring';

    protected $description = 'Post this month’s rows for due recurring expense templates';

    public function handle(GenerateRecurringExpenses $generate): int
    {
        $result = $generate->handle();

        $this->info("Recurring expenses posted: {$result['generated']} generated, {$result['skipped']} not yet due.");

        return self::SUCCESS;
    }
}
