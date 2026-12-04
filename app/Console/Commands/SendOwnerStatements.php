<?php

namespace App\Console\Commands;

use App\Actions\Statements\QueueOwnerStatements;
use App\Models\Organization;
use App\Models\OwnerStatementDelivery;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendOwnerStatements extends Command
{
    protected $signature = 'statements:send-owner-scheduled {--dry-run : Show what would be queued without queueing}';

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

                    if ((int) $today->day < (int) ($settings['owner_statement_send_day'] ?? 1)) {
                        continue;
                    }

                    $didQueue = false;

                    foreach ($organization->properties()->orderBy('name')->get(['id', 'name']) as $property) {
                        $latest = OwnerStatementDelivery::query()
                            ->where('organization_id', $organization->id)
                            ->where('property_id', $property->id)
                            ->where('kind', 'property')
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

                        $cursor = $start;

                        while ($cursor->lessThanOrEqualTo($period)) {
                            $exists = OwnerStatementDelivery::query()
                                ->where('organization_id', $organization->id)
                                ->where('property_id', $property->id)
                                ->where('kind', 'property')
                                ->where('year', $cursor->year)
                                ->where('month', $cursor->month)
                                ->whereIn('status', [OwnerStatementDelivery::STATUS_QUEUED, OwnerStatementDelivery::STATUS_SENT])
                                ->exists();

                            if (! $exists) {
                                if (! $this->option('dry-run')) {
                                    $queue->handle($organization, $cursor->year, $cursor->month, [$property->id]);
                                }
                                $didQueue = true;
                            }

                            $cursor = $cursor->addMonthNoOverflow();
                        }
                    }

                    if (! $didQueue) {
                        continue;
                    }

                    $queuedOrganizations++;
                }
            });

        $this->info(($this->option('dry-run') ? '[dry run] ' : '')."Scheduled owner statements queued for {$queuedOrganizations} organization(s).");

        return self::SUCCESS;
    }
}
