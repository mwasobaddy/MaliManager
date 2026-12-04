<?php

namespace App\Jobs;

use App\Mail\OwnerStatementMail;
use App\Models\Notification;
use App\Models\OwnerStatementDelivery;
use App\Services\DocumentSharing;
use App\Services\NotificationService;
use App\Services\OwnerStatementPdfStore;
use App\Services\OwnerStatementService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * One owner-statement recipient. Email gets the PDF attachment; SMS gets a
 * short message with the revocable share link. Each row owns its own
 * attempts and result, so one failed recipient never blocks another.
 */
class SendOwnerStatementJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $deliveryId) {}

    public function uniqueId(): string
    {
        return "owner-statement-delivery:{$this->deliveryId}";
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(
        OwnerStatementService $statements,
        OwnerStatementPdfStore $pdfStore,
        NotificationService $notifications,
    ): void {
        $delivery = OwnerStatementDelivery::query()
            ->with(['organization', 'property'])
            ->find($this->deliveryId);

        if ($delivery === null
            || $delivery->status === OwnerStatementDelivery::STATUS_SENT
            || $delivery->status === OwnerStatementDelivery::STATUS_SKIPPED) {
            return;
        }

        $delivery->increment('attempts');

        try {
            abort_if($delivery->organization === null || $delivery->property === null, 422, 'The property no longer exists.');
            abort_if($delivery->channel === null || $delivery->address === null, 422, 'No recipient on the delivery.');

            $statement = $statements->forProperty(
                $delivery->organization,
                $delivery->property,
                $delivery->year,
                $delivery->month,
                true,
            );

            $share = app(DocumentSharing::class)->forOwnerStatement(
                $delivery->property,
                $delivery->year,
                $delivery->month,
            );
            $url = app(DocumentSharing::class)->url($share);
            $subject = "Owner statement — {$delivery->property->name} · {$statement['month_label']}";

            if ($delivery->channel === 'sms') {
                $notifications->sendSmsTo(
                    $delivery->address,
                    "{$delivery->property->name} {$statement['month_label']} owner statement is ready. View: {$url}",
                    'owner_statement',
                    $delivery->organization,
                    [
                        'property_id' => $delivery->property_id,
                        'year' => $delivery->year,
                        'month' => $delivery->month,
                    ],
                );
            } else {
                $pdf = Storage::disk('local')->get($pdfStore->path(
                    $delivery->organization,
                    $delivery->property,
                    $delivery->year,
                    $delivery->month,
                ));

                $record = Notification::create([
                    'organization_id' => $delivery->organization_id,
                    'user_id' => $delivery->organization->owner()
                        ->where('users.email', $delivery->address)
                        ->value('users.id'),
                    'event' => 'owner_statement',
                    'channel' => Notification::CHANNEL_MAIL,
                    'subject' => $subject,
                    'body' => null,
                    'status' => Notification::STATUS_QUEUED,
                    'metadata' => [
                        'property_id' => $delivery->property_id,
                        'year' => $delivery->year,
                        'month' => $delivery->month,
                    ],
                ]);

                try {
                    Mail::to($delivery->address)->send(new OwnerStatementMail(
                        $delivery->property->name,
                        $statement['month_label'],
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
                'status' => OwnerStatementDelivery::STATUS_SENT,
                'error' => null,
                'sent_at' => now(),
            ])->save();
        } catch (\Throwable $exception) {
            $delivery->fill([
                'status' => OwnerStatementDelivery::STATUS_FAILED,
                'error' => $exception->getMessage(),
            ])->save();

            throw $exception;
        }
    }
}
