<?php

namespace App\Console\Commands;

use App\Jobs\SendBillingReminderJob;
use App\Models\Organization;
use Illuminate\Console\Command;

class SendBillingReminders extends Command
{
    protected $signature = 'billing:remind {--organization= : Limit to one organization id}';

    protected $description = 'Remind owners whose trial is ending or lapsed, on each owner\'s preferred channel';

    public function handle(): int
    {
        // Paid plan, trial started, no active subscription. Anything else
        // needs nothing: free plans never bill, subscribers already paid.
        $organizations = Organization::query()
            ->whereHas('plan', fn ($query) => $query->where('price', '>', 0))
            ->whereNotNull('trial_ends_at')
            ->where(function ($query) {
                $query->whereNull('subscription_ends_at')
                    ->orWhere('subscription_ends_at', '<', now());
            })
            ->when($this->option('organization'), fn ($query) => $query->whereKey((int) $this->option('organization')))
            ->get(['id', 'name']);

        foreach ($organizations as $organization) {
            SendBillingReminderJob::dispatch($organization->id, now()->toDateString());
        }

        $this->info("Billing reminders queued for {$organizations->count()} organization(s).");

        return self::SUCCESS;
    }
}
