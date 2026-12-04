<?php

namespace App\Jobs;

use App\Mail\OwnerStatementMail;
use App\Models\Notification;
use App\Models\OwnerStatementDelivery;
use App\Services\DocumentSharing;
use App\Services\OwnerStatementService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * One property's queued owner statement. The delivery row owns the
 * recipient list, attempts and result, so a retry shares the same trail.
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

    public function handle(OwnerStatementService $statements): void
    {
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
            $pdf = Pdf::loadView('documents.owner-statement-pdf', $statement)->output();
            $subject = "Owner statement — {$delivery->property->name} · {$statement['month_label']}";
            $sent = 0;
            $lastError = null;

            foreach (($delivery->recipients ?? []) as $email) {
                $record = Notification::create([
                    'organization_id' => $delivery->organization_id,
                    'user_id' => $delivery->organization->owner()->where('users.email', $email)->value('users.id'),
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
                    Mail::to($email)->send(new OwnerStatementMail(
                        $delivery->property->name,
                        $statement['month_label'],
                        $url,
                        $pdf,
                    ));
                    $record->forceFill(['status' => Notification::STATUS_SENT, 'sent_at' => now()])->save();
                    $sent++;
                } catch (\Throwable $exception) {
                    $lastError = $exception->getMessage();
                    $record->forceFill(['status' => Notification::STATUS_FAILED, 'error' => $lastError])->save();
                }
            }

            abort_if($sent === 0, 422, $lastError ?? 'No owner accepted the statement.');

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
