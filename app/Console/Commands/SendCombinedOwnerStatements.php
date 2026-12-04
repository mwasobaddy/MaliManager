<?php

namespace App\Console\Commands;

use App\Actions\Statements\QueueCombinedOwnerStatements;
use App\Models\Organization;
use App\Models\OwnerStatementDelivery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendCombinedOwnerStatements extends Command
{
    protected $signature = 'statements:send-owner-combined-scheduled {--dry-run : Show what would be queued without queueing}';

    protected $description = 'Queue last month combined owner statements for organizations whose send day is today';

    public function handle(QueueCombinedOwnerStatements $queue): int
    {
        $today = now();
        $period = $today->copy()->subMonthNoOverflow();
        $queuedOrganizations = 0;

        Organization::query()
            ->orderBy('id')
            ->chunkById(100, function ($organizations) use ($queue, $today, $period, &$queuedOrganizations): void {
                foreach ($organizations as $organization) {
                    $settings = $organization->settings ?? [];

                    if (! ($settings['owner_combined_auto_send'] ?? false)) {
                        continue;
                    }

                    if ((int) $today->day < (int) ($settings['owner_combined_send_day'] ?? 1)) {
                        continue;
                    }

                    $latest = OwnerStatementDelivery::query()
                        ->where('organization_id', $organization->id)
                        ->where('kind', 'combined')
                        ->whereIn('status', [OwnerStatementDelivery::STATUS_QUEUED, OwnerStatementDelivery::STATUS_SENT])
                        ->orderByDesc('year')
                        ->orderByDesc('month')
                        ->first();

                    $start = $latest
                        ? CarbonImmutable::create($latest->year, $latest->month, 1)->addMonthNoOverflow()
                        : $period->copy()->startOfMonth();
                    $floor = $period->copy()->subMonthsNoOverflow(11)->startOfMonth();

                    if ($start->lessThan($floor)) {
                        $start = $floor;
                    }

                    if ($start->greaterThan($period)) {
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

                    $cursor = $start;

                    while ($cursor->lessThanOrEqualTo($period)) {
                        if (! $this->option('dry-run')) {
                            $queue->handle($organization, $cursor->year, $cursor->month);
                        }
                        $cursor = $cursor->addMonthNoOverflow();
                    }

                    $queuedOrganizations++;
                }
            });

        $this->info(($this->option('dry-run') ? '[dry run] ' : '')."Scheduled combined owner statements queued for {$queuedOrganizations} organization(s).");

        return self::SUCCESS;
    }
}
