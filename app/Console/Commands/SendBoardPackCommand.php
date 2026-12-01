<?php

namespace App\Console\Commands;

use App\Jobs\SendBoardPackJob;
use App\Models\Organization;
use Illuminate\Console\Command;

class SendBoardPackCommand extends Command
{
    protected $signature = 'board-pack:send';

    protected $description = 'Email due board packs (weekly/monthly) to owners and managers';

    public function handle(): int
    {
        $organizations = Organization::query()
            ->whereIn('settings->board_pack_frequency', ['weekly', 'monthly'])
            ->get(['id', 'name']);

        foreach ($organizations as $organization) {
            SendBoardPackJob::dispatch($organization->id, now()->toDateString());
        }

        $this->info("Board packs queued for {$organizations->count()} organization(s).");

        return self::SUCCESS;
    }
}
