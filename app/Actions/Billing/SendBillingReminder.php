<?php

namespace App\Actions\Billing;

use App\Models\Organization;
use App\Services\NotificationService;
use App\Services\Service;

/**
 * One organization's billing reminders: owners whose trial is ending
 * or lapsed hear about it on their own channel. Paid-up and free
 * plans need nothing, so most calls are quiet no-ops.
 */
class SendBillingReminder extends Service
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * @return array{sent: int}
     */
    public function handle(Organization $organization): array
    {
        $endsAt = $organization->trial_ends_at;

        if ($endsAt === null) {
            return ['sent' => 0];
        }

        $lapsed = $endsAt->isPast();
        $upcoming = ! $lapsed && $endsAt->lessThanOrEqualTo(now()->addDays(3));

        if (! $upcoming && ! $lapsed) {
            return ['sent' => 0];
        }

        $sent = 0;
        $owners = $organization->users()->wherePivot('is_owner', true)->get();

        foreach ($owners as $owner) {
            $body = $upcoming
                ? "Your {$organization->plan->name} free trial for {$organization->name} ends on {$organization->trial_ends_at->toDateString()}. Pay to stay on {$organization->plan->name} without interruption."
                : "Your {$organization->plan->name} trial for {$organization->name} ended on {$organization->trial_ends_at->toDateString()}. Pay now to restore full limits.";

            if ($this->notifications->sendBillingReminder(
                $owner,
                $organization->name,
                $organization->plan->name,
                $body,
                $organization,
            )) {
                $sent++;
            }
        }

        return ['sent' => $sent];
    }
}
