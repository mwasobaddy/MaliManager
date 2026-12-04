<?php

declare(strict_types=1);

namespace App\Actions\Inspections;

use App\Mail\InspectionReportMail;
use App\Models\Inspection;
use App\Models\Lease;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;
use App\Services\DocumentSharing;
use App\Services\InspectionReportService;
use App\Services\Service;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Mail;

/**
 * Email an inspection report PDF and public link to the active tenant and
 * the organization's owner accounts. Best effort per recipient.
 */
class SendInspectionReport extends Service
{
    public function __construct(private InspectionReportService $reports) {}

    /**
     * @return array{sent: int, skipped: int}
     */
    public function handle(Inspection $inspection, User $actor): array
    {
        abort_if($inspection->ai_report === null, 422, 'Generate the report before sending it.');
        $inspection->loadMissing(['property.organization', 'unit']);
        $organization = $inspection->property?->organization;
        abort_if($organization === null, 422, 'The property has no organization.');

        $payload = $this->reports->payload($inspection, true, true);
        $pdf = Pdf::loadView('documents.inspection-report-pdf', $payload)->output();
        $share = app(DocumentSharing::class)->forInspectionReport($inspection, $actor);
        $url = app(DocumentSharing::class)->url($share);

        $tenantEmail = Lease::query()
            ->where('unit_id', $inspection->unit_id)
            ->where('status', 'active')
            ->with('person:id,email')
            ->latest('id')
            ->first()
            ?->person?->email;

        $recipients = collect([
            $tenantEmail,
            ...$organization->owner()->pluck('users.email')->all(),
        ])->filter(fn ($email): bool => filled($email))
            ->map(fn ($email): string => (string) $email)
            ->unique()
            ->values();

        $sent = 0;
        $skipped = 0;

        foreach ($recipients as $email) {
            $record = Notification::create([
                'organization_id' => $organization->id,
                'user_id' => User::query()->where('email', $email)->value('id'),
                'event' => 'inspection_report',
                'channel' => Notification::CHANNEL_MAIL,
                'subject' => 'Inspection report — '.$inspection->title,
                'body' => null,
                'status' => Notification::STATUS_QUEUED,
                'metadata' => ['inspection_id' => $inspection->id],
            ]);

            try {
                Mail::to($email)->send(new InspectionReportMail(
                    (string) $inspection->property?->name,
                    $inspection->title,
                    $url,
                    $pdf,
                ));
                $record->forceFill(['status' => Notification::STATUS_SENT, 'sent_at' => now()])->save();
                $sent++;
            } catch (\Throwable $exception) {
                $record->forceFill(['status' => Notification::STATUS_FAILED, 'error' => $exception->getMessage()])->save();
                $skipped++;
            }
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }
}
