<?php

namespace App\Console\Commands;

use App\Models\Audit;
use Illuminate\Console\Command;

class VerifyAuditChain extends Command
{
    protected $signature = 'audit:verify-chain {--tenant= : Verify only one tenant id}';

    protected $description = 'Verify the tamper-evident audit hash chain';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $breaks = Audit::verifyChain($this->option('tenant'));

        if ($breaks === []) {
            $this->info('Audit chain intact.');

            return self::SUCCESS;
        }

        foreach ($breaks as $break) {
            $this->error($break);
        }

        return self::FAILURE;
    }
}
