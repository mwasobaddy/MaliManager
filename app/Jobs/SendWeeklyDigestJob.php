<?php

namespace App\Jobs;

use App\Actions\Digest\SendWeeklyDigest;
use App\Models\Organization;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One queued weekly digest per organization: idempotent per
 * organization per week, so a retried Monday never double-sends.
 */
class SendWeeklyDigestJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $organizationId,
        public string $week,
    ) {}

    public function uniqueId(): string
    {
        return "weekly-digest:{$this->organizationId}:{$this->week}";
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(SendWeeklyDigest $send): void
    {
        $organization = Organization::query()->whereKey($this->organizationId)->first();

        if ($organization === null) {
            return;
        }

        $send->handle($organization);
    }
}
