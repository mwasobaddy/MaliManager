<?php

namespace App\Jobs;

use App\Actions\Leases\SendRentReminder;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;

/**
 * One queued rent reminder: idempotent per lease per day (a second
 * dispatch for the same lease and date collapses into the first), and
 * SMS sends share the gateway rate limit instead of bursting.
 */
class SendRentReminderJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $leaseId,
        public int $actorId,
        public string $date,
    ) {}

    public function uniqueId(): string
    {
        return "rent-reminder:{$this->leaseId}:{$this->date}";
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new RateLimited('sms'))->releaseAfter(60)];
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(SendRentReminder $remind): void
    {
        $lease = Lease::query()->whereKey($this->leaseId)->first();
        $actor = User::query()->whereKey($this->actorId)->first();

        if ($lease === null || $actor === null) {
            return;
        }

        try {
            $remind->handle($lease, $actor);
        } catch (\DomainException $exception) {
            // Paid up, throttled, or unreachable: a skip, not a failure.
            // Throwing here would retry (and fail) a correct decision.
            logger()->info('Queued rent reminder skipped.', [
                'lease_id' => $this->leaseId,
                'reason' => $exception->getMessage(),
            ]);
        }
    }
}
