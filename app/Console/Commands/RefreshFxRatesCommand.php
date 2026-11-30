<?php

namespace App\Console\Commands;

use App\Actions\Fx\RefreshFxRates;
use Illuminate\Console\Command;

/**
 * Daily foreign-exchange refresh for the reconciliation summary. FX moves
 * slowly, so once a day before business hours is plenty; a failed fetch
 * keeps yesterday's rates (the action never blanks the table).
 */
class RefreshFxRatesCommand extends Command
{
    protected $signature = 'fx:refresh';

    protected $description = 'Refresh per-currency conversion rates to KES from the configured rates API';

    public function handle(RefreshFxRates $refresh): int
    {
        $result = $refresh->handle();

        $this->info("FX rates refreshed: {$result['updated']} currencies against {$result['base']}.");

        return self::SUCCESS;
    }
}
