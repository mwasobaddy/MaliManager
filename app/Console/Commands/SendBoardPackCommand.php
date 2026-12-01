<?php

namespace App\Console\Commands;

use App\Actions\BoardPack\SendBoardPack;
use App\Models\Organization;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('board-pack:send')]
#[Description('Email due board packs (weekly/monthly) to owners and managers')]
class SendBoardPackCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SendBoardPack $send): int
    {
        $organizations = Organization::query()
            ->whereIn('settings->board_pack_frequency', ['weekly', 'monthly'])
            ->get(['id', 'name', 'settings']);

        $sent = 0;

        foreach ($organizations as $organization) {
            if (! $send->due($organization)) {
                continue;
            }

            try {
                $result = $send->handle($organization);
                $sent += $result['sent'];
                $this->info("{$result['organization']}: {$result['sent']} sent ({$result['period']}).");
            } catch (\Throwable $exception) {
                report($exception);
                $this->error("{$organization->name}: failed ({$exception->getMessage()}).");
            }
        }

        $this->info("Board packs done: {$sent} emails.");

        return self::SUCCESS;
    }
}
