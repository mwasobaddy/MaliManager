<?php

declare(strict_types=1);

namespace App\Actions\Statements;

use App\Jobs\SendOwnerStatementJob;
use App\Models\Organization;
use App\Models\OwnerStatementDelivery;
use App\Services\Service;

/**
 * Queue one owner statement per property for a month. Owners are the
 * organization's owner accounts; a property with no owner email gets a
 * skipped row so the log explains why nothing went out.
 */
class QueueOwnerStatements extends Service
{
    /**
     * @return array{queued: int, skipped: int}
     */
    public function handle(Organization $organization, int $year, int $month): array
    {
        $recipients = $organization->owner()
            ->whereNotNull('users.email')
            ->pluck('users.email')
            ->map(fn ($email): string => (string) $email)
            ->unique()
            ->values()
            ->all();

        $queued = 0;
        $skipped = 0;

        foreach ($organization->properties()->orderBy('name')->get() as $property) {
            $delivery = OwnerStatementDelivery::query()->updateOrCreate(
                [
                    'organization_id' => $organization->id,
                    'property_id' => $property->id,
                    'year' => $year,
                    'month' => $month,
                ],
                [
                    'recipients' => $recipients,
                    'status' => $recipients === [] ? OwnerStatementDelivery::STATUS_SKIPPED : OwnerStatementDelivery::STATUS_QUEUED,
                    'error' => $recipients === [] ? 'No owner email on the organization.' : null,
                    'sent_at' => null,
                ],
            );

            if ($recipients === []) {
                $skipped++;

                continue;
            }

            SendOwnerStatementJob::dispatch($delivery->id);
            $queued++;
        }

        return ['queued' => $queued, 'skipped' => $skipped];
    }
}
