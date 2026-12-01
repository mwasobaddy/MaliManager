<?php

namespace App\Jobs;

use App\Actions\BoardPack\SendBoardPack;
use App\Models\Organization;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One queued board pack per organization: idempotent per organization
 * per day, so a retried morning never double-sends the PDF.
 */
class SendBoardPackJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $organizationId,
        public string $date,
    ) {}

    public function uniqueId(): string
    {
        return "board-pack:{$this->organizationId}:{$this->date}";
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(SendBoardPack $send): void
    {
        $organization = Organization::query()->whereKey($this->organizationId)->first();

        if ($organization === null) {
            return;
        }

        if (! $send->due($organization)) {
            return;
        }

        $send->handle($organization);
    }
}
