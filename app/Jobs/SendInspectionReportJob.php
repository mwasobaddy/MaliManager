<?php

namespace App\Jobs;

use App\Mail\InspectionReportMail;
use App\Models\InspectionReportDelivery;
use App\Models\Notification;
use App\Models\User;
use App\Services\DocumentSharing;
use App\Services\InspectionReportPdfStore;
use App\Services\InspectionReportService;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * One inspection-report recipient. Email gets the PDF; SMS gets the link.
 */
class SendInspectionReportJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $deliveryId) {}

    public function uniqueId(): string
    {
        return "inspection-report-delivery:{$this->deliveryId}";
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(
        InspectionReportService $reports,
        InspectionReportPdfStore $pdfs,
        NotificationService $notifications,
    ): void {
        $delivery = InspectionReportDelivery::query()
            ->with(['inspection.property.organization', 'inspection.unit'])
            ->find($this->deliveryId);

        if ($delivery === null
            || $delivery->status === InspectionReportDelivery::STATUS_SENT
            || $delivery->status === InspectionReportDelivery::STATUS_SKIPPED) {
            return;
        }

        $delivery->increment('attempts');

        try {
            $inspection = $delivery->inspection;
            abort_if($inspection === null || $inspection->ai_report === null, 422, 'The report no longer exists.');

            $share = app(DocumentSharing::class)->forInspectionReport($inspection);
            $url = app(DocumentSharing::class)->url($share);
            $payload = $reports->payload($inspection, true, true);
            $subject = 'Inspection report — '.$inspection->title;

            if ($delivery->channel === 'sms') {
                $notifications->sendSmsTo(
                    $delivery->address,
                    $subject.'. View: '.$url,
                    'inspection_report',
                    $delivery->organization,
                    ['inspection_id' => $inspection->id],
                );
            } else {
                $pdf = $pdfs->contents($pdfs->path($inspection));
                $record = Notification::create([
                    'organization_id' => $delivery->organization_id,
                    'user_id' => $delivery->recipient_user_id ?? User::query()->where('email', $delivery->address)->value('id'),
                    'event' => 'inspection_report',
                    'channel' => Notification::CHANNEL_MAIL,
                    'subject' => $subject,
                    'body' => null,
                    'status' => Notification::STATUS_QUEUED,
                    'metadata' => ['inspection_id' => $inspection->id],
                ]);

                try {
                    Mail::to($delivery->address)->send(new InspectionReportMail(
                        (string) $inspection->property?->name,
                        $inspection->title,
                        $url,
                        $pdf,
                    ));
                    $record->forceFill(['status' => Notification::STATUS_SENT, 'sent_at' => now()])->save();
                } catch (\Throwable $exception) {
                    $record->forceFill(['status' => Notification::STATUS_FAILED, 'error' => $exception->getMessage()])->save();

                    throw $exception;
                }
            }

            $delivery->fill([
                'share_id' => $share->id,
                'status' => InspectionReportDelivery::STATUS_SENT,
                'error' => null,
                'sent_at' => now(),
            ])->save();
        } catch (\Throwable $exception) {
            $delivery->fill([
                'status' => InspectionReportDelivery::STATUS_FAILED,
                'error' => $exception->getMessage(),
            ])->save();

            throw $exception;
        }
    }
}
