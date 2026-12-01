<?php

namespace App\Jobs;

use App\Actions\Billing\SendBillingReminder;
use App\Models\Organization;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One queued billing-reminder pass for an organization: idempotent per
 * organization per day, so a retried morning never double-reminds.
 */
class SendBillingReminderJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $organizationId,
        public string $date,
    ) {}

    public function uniqueId(): string
    {
        return "billing-reminder:{$this->organizationId}:{$this->date}";
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(SendBillingReminder $send): void
    {
        $organization = Organization::query()->whereKey($this->organizationId)->first();

        if ($organization === null) {
            return;
        }

        $send->handle($organization);
    }
}
