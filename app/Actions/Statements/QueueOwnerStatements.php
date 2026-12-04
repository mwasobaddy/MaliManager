<?php

declare(strict_types=1);

namespace App\Actions\Statements;

use App\Jobs\SendOwnerStatementJob;
use App\Models\Organization;
use App\Models\OwnerStatementDelivery;
use App\Services\OwnerRecipientService;
use App\Services\Service;

/**
 * Queue one owner statement per property recipient for a month. A
 * property may name its own emails/phones; otherwise the organization's
 * owner accounts are used. Re-sending replaces the month's delivery rows
 * so the log reflects the current recipient list.
 */
class QueueOwnerStatements extends Service
{
    public function __construct(private OwnerRecipientService $recipients) {}

    /**
     * @return array{queued: int, skipped: int}
     */
    public function handle(Organization $organization, int $year, int $month): array
    {
        $queued = 0;
        $skipped = 0;

        foreach ($organization->properties()->orderBy('name')->get() as $property) {
            OwnerStatementDelivery::query()
                ->where('organization_id', $organization->id)
                ->where('property_id', $property->id)
                ->where('year', $year)
                ->where('month', $month)
                ->delete();

            $recipients = $this->recipients->forProperty($organization, $property);

            if ($recipients === []) {
                OwnerStatementDelivery::create([
                    'organization_id' => $organization->id,
                    'property_id' => $property->id,
                    'year' => $year,
                    'month' => $month,
                    'channel' => null,
                    'address' => null,
                    'recipients' => null,
                    'status' => OwnerStatementDelivery::STATUS_SKIPPED,
                    'error' => 'No owner email or phone on the property or organization.',
                    'sent_at' => null,
                ]);

                $skipped++;

                continue;
            }

            foreach ($recipients as $recipient) {
                $delivery = OwnerStatementDelivery::create([
                    'organization_id' => $organization->id,
                    'property_id' => $property->id,
                    'year' => $year,
                    'month' => $month,
                    'channel' => $recipient['channel'],
                    'address' => $recipient['address'],
                    'status' => OwnerStatementDelivery::STATUS_QUEUED,
                    'error' => null,
                    'sent_at' => null,
                ]);

                SendOwnerStatementJob::dispatch($delivery->id);
                $queued++;
            }
        }

        return ['queued' => $queued, 'skipped' => $skipped];
    }
}
