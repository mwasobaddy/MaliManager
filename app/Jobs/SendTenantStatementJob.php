<?php

namespace App\Jobs;

use App\Mail\OperationalNoticeMail;
use App\Models\Notification;
use App\Models\StatementDelivery;
use App\Services\DocumentSharing;
use App\Services\NotificationService;
use App\Services\TenantStatementService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * One queued tenant statement. Delivery status and attempts live on the
 * row, so a retry from the log and a scheduled run share the same trail.
 */
class SendTenantStatementJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $deliveryId) {}

    public function uniqueId(): string
    {
        return "statement-delivery:{$this->deliveryId}";
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(
        TenantStatementService $statements,
        NotificationService $notifications,
    ): void {
        $delivery = StatementDelivery::query()
            ->with(['lease.person', 'lease.unit', 'lease.property', 'organization'])
            ->find($this->deliveryId);

        if ($delivery === null || $delivery->status === StatementDelivery::STATUS_SENT) {
            return;
        }

        if ($delivery->status === StatementDelivery::STATUS_SKIPPED) {
            return;
        }

        $delivery->increment('attempts');

        try {
            $lease = $delivery->lease;
            abort_if($lease === null, 422, 'The tenancy no longer exists.');

            $statement = $statements->forLease($lease, $delivery->year, $delivery->month);
            $share = app(DocumentSharing::class)->forStatement($lease, $delivery->year, $delivery->month);
            $url = app(DocumentSharing::class)->url($share);
            $account = $delivery->recipient;
            $locale = $notifications->normalizeLocale($account?->locale);
            $subject = __('simple.statement.subject', ['month' => $statement['month_label']], $locale);
            $body = __('simple.statement.message', [
                'month' => $statement['month_label'],
                'currency' => $statement['currency'],
                'balance' => $statement['balance_now'],
                'url' => $url,
            ], $locale);

            if ($account !== null) {
                abort_unless(
                    $notifications->sendOperationalNotice($account, $subject, $body, $url, 'operational_notice', $delivery->organization),
                    422,
                    'The statement could not be delivered.',
                );
            } elseif (filled($delivery->phone)) {
                $notifications->sendSmsTo((string) $delivery->phone, "{$subject}: {$body}", 'operational_notice', $delivery->organization, [
                    'lease_id' => $delivery->lease_id,
                    'statement' => $statement['month_label'],
                ]);
            } elseif (filled($delivery->email)) {
                $record = Notification::create([
                    'organization_id' => $delivery->organization_id,
                    'user_id' => null,
                    'event' => 'operational_notice',
                    'channel' => Notification::CHANNEL_MAIL,
                    'subject' => $subject,
                    'body' => $body,
                    'status' => Notification::STATUS_QUEUED,
                    'metadata' => ['lease_id' => $delivery->lease_id],
                ]);

                Mail::to($delivery->email)->send(new OperationalNoticeMail($subject, $body, $url));
                $record->forceFill(['status' => Notification::STATUS_SENT, 'sent_at' => now()])->save();
            } else {
                abort(422, 'No contact on the tenant.');
            }

            $delivery->fill([
                'share_id' => $share->id,
                'status' => StatementDelivery::STATUS_SENT,
                'error' => null,
                'sent_at' => now(),
            ])->save();
        } catch (\Throwable $exception) {
            $delivery->fill([
                'status' => StatementDelivery::STATUS_FAILED,
                'error' => $exception->getMessage(),
            ])->save();

            throw $exception;
        }
    }
}
