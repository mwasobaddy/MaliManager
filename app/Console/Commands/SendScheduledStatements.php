<?php

namespace App\Console\Commands;

use App\Actions\Statements\QueueTenantStatements;
use App\Models\Organization;
use App\Models\StatementDelivery;
use App\Models\User;
use Illuminate\Console\Command;

class SendScheduledStatements extends Command
{
    protected $signature = 'statements:send-scheduled';

    protected $description = 'Queue last month statements for organizations whose send day is today';

    public function handle(QueueTenantStatements $queue): int
    {
        $today = now();
        $period = $today->copy()->subMonthNoOverflow();
        $queuedOrganizations = 0;

        Organization::query()
            ->orderBy('id')
            ->chunkById(100, function ($organizations) use ($queue, $today, $period, &$queuedOrganizations): void {
                foreach ($organizations as $organization) {
                    $settings = $organization->settings ?? [];

                    if (! ($settings['statement_auto_send'] ?? false)) {
                        continue;
                    }

                    if ((int) ($settings['statement_send_day'] ?? 1) !== (int) $today->day) {
                        continue;
                    }

                    $exists = StatementDelivery::query()
                        ->where('organization_id', $organization->id)
                        ->where('year', $period->year)
                        ->where('month', $period->month)
                        ->whereIn('status', [StatementDelivery::STATUS_QUEUED, StatementDelivery::STATUS_SENT])
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $owner = User::query()
                        ->whereHas('organizations', fn ($query) => $query
                            ->where('organizations.id', $organization->id)
                            ->where('organization_user.is_owner', true))
                        ->orderBy('id')
                        ->first();

                    if ($owner === null) {
                        continue;
                    }

                    $queue->handle($owner, $organization, (int) $period->year, (int) $period->month);
                    $queuedOrganizations++;
                }
            });

        $this->info("Scheduled statements queued for {$queuedOrganizations} organization(s).");

        return self::SUCCESS;
    }
}
