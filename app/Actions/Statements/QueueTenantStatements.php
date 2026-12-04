<?php

declare(strict_types=1);

namespace App\Actions\Statements;

use App\Jobs\SendTenantStatementJob;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\StatementDelivery;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Service;

/**
 * Queue one delivery row per active tenancy for a month. Contactless
 * tenants get a skipped row so the log explains why nothing was sent.
 */
class QueueTenantStatements extends Service
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * @return array{queued: int, skipped: int}
     */
    public function handle(User $actor, Organization $organization, int $year, int $month): array
    {
        $leases = Lease::query()
            ->whereIn('property_id', $organization->properties()->pluck('id'))
            ->where('status', 'active')
            ->with('person')
            ->get();

        $queued = 0;
        $skipped = 0;

        foreach ($leases as $lease) {
            $person = $lease->person;
            $account = $person !== null
                ? User::query()->where('person_id', $person->id)->first()
                : null;
            $phone = $person?->phone;
            $email = $person?->email;

            $channel = $account !== null
                ? ($account->prefersSms() && filled($account->phone) ? 'sms' : 'email')
                : (filled($phone) ? 'sms' : (filled($email) ? 'email' : null));

            $delivery = StatementDelivery::query()->updateOrCreate(
                [
                    'organization_id' => $organization->id,
                    'lease_id' => $lease->id,
                    'year' => $year,
                    'month' => $month,
                ],
                [
                    'recipient_user_id' => $account?->id,
                    'channel' => $channel,
                    'phone' => $phone,
                    'email' => $email,
                    'status' => $channel === null ? StatementDelivery::STATUS_SKIPPED : StatementDelivery::STATUS_QUEUED,
                    'error' => $channel === null ? 'No phone or email on the tenant.' : null,
                    'sent_at' => null,
                ],
            );

            if ($channel === null) {
                $skipped++;

                continue;
            }

            SendTenantStatementJob::dispatch($delivery->id);
            $queued++;
        }

        return ['queued' => $queued, 'skipped' => $skipped];
    }
}
