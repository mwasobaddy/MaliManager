<?php

declare(strict_types=1);

namespace App\Actions\Statements;

use App\Jobs\SendOwnerStatementJob;
use App\Models\Organization;
use App\Models\OwnerStatementDelivery;
use App\Services\OwnerRecipientService;
use App\Services\OwnerStatementPdfStore;
use App\Services\Service;
use Illuminate\Support\Str;

/**
 * Queue one owner statement per property recipient for a month. A
 * property may name its own emails/phones; otherwise the organization's
 * owner accounts are used. Each send gets a run id, so re-sending keeps
 * the previous attempt history instead of deleting it.
 */
class QueueOwnerStatements extends Service
{
    public function __construct(
        private OwnerRecipientService $recipients,
        private OwnerStatementPdfStore $pdfs,
    ) {}

    /**
     * @return array{queued: int, skipped: int}
     */
    /**
     * @param  list<int>|null  $propertyIds
     * @return array{queued: int, skipped: int}
     */
    public function handle(Organization $organization, int $year, int $month, ?array $propertyIds = null): array
    {
        $runId = (string) Str::ulid();
        $queued = 0;
        $skipped = 0;

        foreach ($organization->properties()
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('id', $propertyIds))
            ->orderBy('name')
            ->get() as $property) {
            $this->pdfs->forget($organization, $property, $year, $month);

            $recipients = $this->recipients->forProperty($organization, $property);

            if ($recipients === []) {
                OwnerStatementDelivery::create([
                    'organization_id' => $organization->id,
                    'property_id' => $property->id,
                    'year' => $year,
                    'month' => $month,
                    'run_id' => $runId,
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
                    'run_id' => $runId,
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
