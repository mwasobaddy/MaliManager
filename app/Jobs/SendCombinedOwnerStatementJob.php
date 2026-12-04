<?php

namespace App\Jobs;

use App\Mail\OwnerStatementMail;
use App\Models\Notification;
use App\Models\OwnerStatementDelivery;
use App\Services\CombinedOwnerStatementService;
use App\Services\DocumentSharing;
use App\Services\NotificationService;
use App\Services\OwnerStatementPdfStore;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * One recipient of the combined all-property statement. The combined PDF is
 * built once and reused from the private store; each recipient keeps its own
 * delivery row and attempts.
 */
class SendCombinedOwnerStatementJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $deliveryId) {}

    public function uniqueId(): string
    {
        return "combined-owner-statement:{$this->deliveryId}";
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(
        CombinedOwnerStatementService $statements,
        OwnerStatementPdfStore $pdfStore,
        NotificationService $notifications,
    ): void {
        $delivery = OwnerStatementDelivery::query()
            ->with('organization')
            ->find($this->deliveryId);

        if ($delivery === null
            || $delivery->organization === null
            || $delivery->status === OwnerStatementDelivery::STATUS_SENT
            || $delivery->status === OwnerStatementDelivery::STATUS_SKIPPED) {
            return;
        }

        $delivery->increment('attempts');

        try {
            abort_if($delivery->channel === null || $delivery->address === null, 422, 'No recipient on the delivery.');

            $statement = $statements->forOrganization(
                $delivery->organization,
                $delivery->year,
                $delivery->month,
                [],
                true,
            );

            $share = app(DocumentSharing::class)->forOwnerStatementCombined(
                $delivery->organization,
                $delivery->year,
                $delivery->month,
            );
            $url = app(DocumentSharing::class)->url($share);
            $subject = "Combined owner statement — {$delivery->organization->name} · {$statement['month_label']}";

            if ($delivery->channel === 'sms') {
                $notifications->sendSmsTo(
                    $delivery->address,
                    "{$delivery->organization->name} {$statement['month_label']} combined owner statement is ready. View: {$url}",
                    'owner_statement_combined',
                    $delivery->organization,
                    ['year' => $delivery->year, 'month' => $delivery->month],
                );

                $delivery->fill([
                    'share_id' => $share->id,
                    'status' => OwnerStatementDelivery::STATUS_SENT,
                    'error' => null,
                    'sent_at' => now(),
                ])->save();

                return;
            }

            $pdf = $pdfStore->contents($pdfStore->combinedPath(
                $delivery->organization,
                $delivery->year,
                $delivery->month,
            ));

            $record = Notification::create([
                'organization_id' => $delivery->organization_id,
                'user_id' => $delivery->organization->owner()
                    ->where('users.email', $delivery->address)
                    ->value('users.id'),
                'event' => 'owner_statement_combined',
                'channel' => Notification::CHANNEL_MAIL,
                'subject' => $subject,
                'body' => null,
                'status' => Notification::STATUS_QUEUED,
                'metadata' => ['year' => $delivery->year, 'month' => $delivery->month],
            ]);

            try {
                Mail::to($delivery->address)->send(new OwnerStatementMail(
                    'Combined · '.$delivery->organization->name,
                    $statement['month_label'],
                    $url,
                    $pdf,
                ));
                $record->forceFill(['status' => Notification::STATUS_SENT, 'sent_at' => now()])->save();
            } catch (\Throwable $exception) {
                $record->forceFill(['status' => Notification::STATUS_FAILED, 'error' => $exception->getMessage()])->save();

                throw $exception;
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
