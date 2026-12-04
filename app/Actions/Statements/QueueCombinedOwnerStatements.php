<?php

declare(strict_types=1);

namespace App\Actions\Statements;

use App\Jobs\SendCombinedOwnerStatementJob;
use App\Models\Organization;
use App\Models\OwnerStatementDelivery;
use App\Services\OwnerStatementPdfStore;
use App\Services\Service;
use Illuminate\Support\Str;

/**
 * Queue the combined all-property statement to the organization's owner
 * email accounts. Each send gets a run id; recipients are tracked one row
 * per email like property statements.
 */
class QueueCombinedOwnerStatements extends Service
{
    public function __construct(private OwnerStatementPdfStore $pdfs) {}

    /**
     * @return array{queued: int, skipped: int}
     */
    public function handle(Organization $organization, int $year, int $month): array
    {
        $runId = (string) Str::ulid();
        $this->pdfs->forgetMonth($organization, $year, $month);

        $recipients = [];

        foreach ($organization->owner()->get() as $owner) {
            if (filled($owner->email)) {
                $recipients[] = ['channel' => 'email', 'address' => (string) $owner->email];
            }

            if (filled($owner->phone)) {
                $recipients[] = ['channel' => 'sms', 'address' => (string) $owner->phone];
            }
        }

        $recipients = collect($recipients)->unique(fn (array $recipient): string => $recipient['channel'].':'.$recipient['address'])->values()->all();

        if ($recipients === []) {
            OwnerStatementDelivery::create([
                'organization_id' => $organization->id,
                'kind' => 'combined',
                'property_id' => null,
                'year' => $year,
                'month' => $month,
                'run_id' => $runId,
                'channel' => null,
                'address' => null,
                'status' => OwnerStatementDelivery::STATUS_SKIPPED,
                'error' => 'No owner email on the organization.',
                'sent_at' => null,
            ]);

            return ['queued' => 0, 'skipped' => 1];
        }

        foreach ($recipients as $recipient) {
            $delivery = OwnerStatementDelivery::create([
                'organization_id' => $organization->id,
                'kind' => 'combined',
                'property_id' => null,
                'year' => $year,
                'month' => $month,
                'run_id' => $runId,
                'channel' => $recipient['channel'],
                'address' => $recipient['address'],
                'status' => OwnerStatementDelivery::STATUS_QUEUED,
                'error' => null,
                'sent_at' => null,
            ]);

            SendCombinedOwnerStatementJob::dispatch($delivery->id);
        }

        return ['queued' => count($recipients), 'skipped' => 0];
    }
}
