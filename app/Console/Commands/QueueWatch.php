<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Queue-depth watchdog for uptime monitors: exits non-zero (and logs)
 * when the backlog or the failed pile crosses the threshold, so paging
 * does not depend on anyone opening the dashboard.
 */
class QueueWatch extends Command
{
    protected $signature = 'queue:watch {--max=500 : Fail when more than this many jobs are waiting} {--failed-max=10 : Fail when more than this many jobs have failed}';

    protected $description = 'Fail when the queue backlog or failed pile crosses a threshold';

    public function handle(): int
    {
        $waiting = (int) DB::table('jobs')->count();
        $failed = (int) DB::table('failed_jobs')->count();

        $this->info("Queue depth: {$waiting} waiting, {$failed} failed.");

        if ($waiting > (int) $this->option('max')) {
            logger()->warning('Queue backlog breached threshold.', ['waiting' => $waiting, 'max' => (int) $this->option('max')]);

            $this->error("Backlog {$waiting} exceeds max {$this->option('max')}.");

            return self::FAILURE;
        }

        if ($failed > (int) $this->option('failed-max')) {
            logger()->warning('Failed jobs breached threshold.', ['failed' => $failed, 'max' => (int) $this->option('failed-max')]);

            $this->error("Failed jobs {$failed} exceed max {$this->option('failed-max')}.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
