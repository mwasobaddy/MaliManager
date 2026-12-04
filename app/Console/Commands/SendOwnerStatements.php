<?php

namespace App\Console\Commands;

use App\Actions\Statements\QueueOwnerStatements;
use App\Models\Organization;
use App\Models\OwnerStatementDelivery;
use App\Models\User;
use Illuminate\Console\Command;

class SendOwnerStatements extends Command
{
    protected $signature = 'statements:send-owner-scheduled';

    protected $description = 'Queue last month owner statements for organizations whose send day is today';

    public function handle(QueueOwnerStatements $queue): int
    {
        $today = now();
        $period = $today->copy()->subMonthNoOverflow();
        $queuedOrganizations = 0;

        Organization::query()
            ->orderBy('id')
            ->chunkById(100, function ($organizations) use ($queue, $today, $period, &$queuedOrganizations): void {
                foreach ($organizations as $organization) {
                    $settings = $organization->settings ?? [];

                    if (! ($settings['owner_statement_auto_send'] ?? false)) {
                        continue;
                    }

                    if ((int) ($settings['owner_statement_send_day'] ?? 1) !== (int) $today->day) {
                        continue;
                    }

                    $exists = OwnerStatementDelivery::query()
                        ->where('organization_id', $organization->id)
                        ->where('year', $period->year)
                        ->where('month', $period->month)
                        ->whereIn('status', [OwnerStatementDelivery::STATUS_QUEUED, OwnerStatementDelivery::STATUS_SENT])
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

                    $queue->handle($organization, (int) $period->year, (int) $period->month);
                    $queuedOrganizations++;
                }
            });

        $this->info("Scheduled owner statements queued for {$queuedOrganizations} organization(s).");

        return self::SUCCESS;
    }
}
