<?php

namespace App\Console\Commands;

use App\Jobs\SendWeeklyDigestJob;
use App\Models\Organization;
use Illuminate\Console\Command;

class SendWeeklyDigest extends Command
{
    protected $signature = 'ai:send-digest {--organization= : Limit to one organization id}';

    protected $description = 'Email a weekly portfolio digest (numbers + AI narrative) to owners and managers';

    public function handle(): int
    {
        $organizations = Organization::query()
            ->when($this->option('organization'), fn ($query) => $query->whereKey((int) $this->option('organization')))
            ->get(['id', 'name']);

        foreach ($organizations as $organization) {
            SendWeeklyDigestJob::dispatch($organization->id, now()->startOfWeek()->toDateString());
        }

        $this->info("Weekly digests queued for {$organizations->count()} organization(s).");

        return self::SUCCESS;
    }
}
