<?php

namespace App\Console\Commands;

use App\Actions\Maintenance\EscalateOverdueRequests;
use Illuminate\Console\Command;

/**
 * Daily SLA enforcement: open requests past their resolve-by climb one
 * escalation level, nudging the assignee first and the owners next.
 * Each level notifies once, so reruns are safe.
 */
class EscalateMaintenanceRequestsCommand extends Command
{
    protected $signature = 'maintenance:escalate';

    protected $description = 'Escalate open maintenance requests past their SLA deadline';

    public function handle(EscalateOverdueRequests $escalate): int
    {
        $result = $escalate->handle();

        $this->info("Maintenance escalated: {$result['escalated']} requests.");

        return self::SUCCESS;
    }
}
