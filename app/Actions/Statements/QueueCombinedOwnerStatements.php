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

        $recipients = $organization->owner()
            ->whereNotNull('users.email')
            ->pluck('users.email')
            ->map(fn ($email): string => (string) $email)
            ->unique()
            ->values()
            ->all();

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

        foreach ($recipients as $email) {
            $delivery = OwnerStatementDelivery::create([
                'organization_id' => $organization->id,
                'kind' => 'combined',
                'property_id' => null,
                'year' => $year,
                'month' => $month,
                'run_id' => $runId,
                'channel' => 'email',
                'address' => $email,
                'status' => OwnerStatementDelivery::STATUS_QUEUED,
                'error' => null,
                'sent_at' => null,
            ]);

            SendCombinedOwnerStatementJob::dispatch($delivery->id);
        }

        return ['queued' => count($recipients), 'skipped' => 0];
    }
}
