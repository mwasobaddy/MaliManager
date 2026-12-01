<?php

namespace App\Console\Commands;

use App\Jobs\SendRentReminderJob;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Automatic tenant nudges for leases the 1am flag job marked overdue. Only
 * leases overdue since before today qualify, so nobody gets a 3am message
 * for rent that fell due this morning. Each reminder runs as its own
 * idempotent job (one per lease per day); the causer is the
 * organization's first owner — it is their business the automation
 * acts for.
 */
class SendOverdueReminders extends Command
{
    protected $signature = 'rent:remind-overdue';

    protected $description = 'Send automatic rent reminders for leases flagged overdue before today';

    /**
     * @var array<int, User|null>
     */
    private array $owners = [];

    public function handle(): int
    {
        $queued = 0;

        Lease::query()
            ->where('status', 'active')
            ->whereNotNull('overdue_since')
            ->whereDate('overdue_since', '<', now()->toDateString())
            ->orderBy('id')
            ->chunkById(200, function ($leases) use (&$queued): void {
                foreach ($leases as $lease) {
                    $actor = $this->ownerFor($lease->organization_id);

                    if ($actor === null) {
                        continue;
                    }

                    SendRentReminderJob::dispatch($lease->id, $actor->id, now()->toDateString());
                    $queued++;
                }
            });

        $this->info("Overdue reminders queued: {$queued}.");

        return self::SUCCESS;
    }

    private function ownerFor(int $organizationId): ?User
    {
        if (! array_key_exists($organizationId, $this->owners)) {
            $this->owners[$organizationId] = User::query()
                ->whereHas('organizations', fn ($query) => $query
                    ->where('organizations.id', $organizationId)
                    ->where('organization_user.is_owner', true))
                ->orderBy('id')
                ->first();
        }

        return $this->owners[$organizationId];
    }
}
