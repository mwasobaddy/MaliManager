<?php

declare(strict_types=1);

namespace App\Actions\Inspections;

use App\Jobs\SendInspectionReportJob;
use App\Models\Inspection;
use App\Models\InspectionReportDelivery;
use App\Models\Lease;
use App\Models\User;
use App\Services\Service;
use Illuminate\Support\Str;

/**
 * Queue an inspection report per recipient/channel. Email recipients get
 * the PDF; phones get a short SMS with the public link.
 */
class QueueInspectionReport extends Service
{
    /**
     * @return array{queued: int, skipped: int}
     */
    public function handle(Inspection $inspection): array
    {
        abort_if($inspection->ai_report === null, 422, 'Generate the report before sending it.');
        $inspection->loadMissing(['property.organization', 'unit']);

        $organization = $inspection->property?->organization;
        abort_if($organization === null, 422, 'The property has no organization.');

        $tenant = Lease::query()
            ->where('unit_id', $inspection->unit_id)
            ->where('status', 'active')
            ->with('person:id,email,phone')
            ->latest('id')
            ->first()
            ?->person;

        $runId = (string) Str::ulid();
        $recipients = [];

        if (filled($tenant?->email)) {
            $recipients[] = ['channel' => 'email', 'address' => (string) $tenant->email];
        }

        if (filled($tenant?->phone)) {
            $recipients[] = ['channel' => 'sms', 'address' => (string) $tenant->phone];
        }

        foreach ($organization->owner()->get() as $owner) {
            if (filled($owner->email)) {
                $recipients[] = ['channel' => 'email', 'address' => (string) $owner->email];
            }

            if (filled($owner->phone)) {
                $recipients[] = ['channel' => 'sms', 'address' => (string) $owner->phone];
            }
        }

        $recipients = collect($recipients)
            ->unique(fn (array $recipient): string => $recipient['channel'].':'.$recipient['address'])
            ->values();

        if ($recipients->isEmpty()) {
            InspectionReportDelivery::create([
                'organization_id' => $organization->id,
                'inspection_id' => $inspection->id,
                'run_id' => $runId,
                'channel' => 'email',
                'address' => '',
                'status' => InspectionReportDelivery::STATUS_SKIPPED,
                'error' => 'No tenant or owner contact.',
            ]);

            return ['queued' => 0, 'skipped' => 1];
        }

        $queued = 0;

        foreach ($recipients as $recipient) {
            $delivery = InspectionReportDelivery::create([
                'organization_id' => $organization->id,
                'inspection_id' => $inspection->id,
                'run_id' => $runId,
                'recipient_user_id' => User::query()->where('email', $recipient['address'])->value('id'),
                'channel' => $recipient['channel'],
                'address' => $recipient['address'],
                'status' => InspectionReportDelivery::STATUS_QUEUED,
            ]);

            SendInspectionReportJob::dispatch($delivery->id);
            $queued++;
        }

        return ['queued' => $queued, 'skipped' => 0];
    }
}
