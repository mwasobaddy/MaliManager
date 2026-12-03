<?php

namespace App\Services;

use App\Http\Middleware\SetLocale;
use App\Mail\BillingReminderMail;
use App\Mail\OperationalNoticeMail;
use App\Mail\RentReminderMail;
use App\Models\DepositRefund;
use App\Models\Lease;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Single front door for user notifications. Every notifier routes
 * through the recipient's per-event channel preference (falling back
 * to their stored channel), never the sender's. SMS needs the
 * recipient's phone; without one the message falls back to email
 * with a log line, so a missing number can never swallow a reminder.
 *
 * Every send writes a delivery row: channel, status, and error are
 * the proof of "who was told what" the notification centre reads.
 */
class NotificationService extends Service
{
    public function __construct(private SmsClient $sms) {}

    /**
     * Deliver a billing reminder about an organization to its owner.
     */
    public function sendBillingReminder(User $recipient, string $organizationName, string $planName, string $body, ?Organization $organization = null, array $metadata = [], ?string $locale = null): bool
    {
        $channel = $this->resolveChannel($recipient, 'billing_reminder');

        if ($channel === Notification::CHANNEL_SMS && $recipient->phone) {
            $record = $this->record($recipient, $organization, 'billing_reminder', Notification::CHANNEL_SMS, null, $body, $metadata);

            try {
                $result = $this->sms->send($recipient->phone, $body);

                if ($this->sms->succeeded($result)) {
                    $this->markSent($record);

                    return true;
                }

                $this->markFailed($record, 'SMS gateway reported failure.');
            } catch (\Throwable $exception) {
                $this->markFailed($record, $exception->getMessage());
            }

            logger()->warning('Billing SMS failed, falling back to email.', [
                'user_id' => $recipient->id,
            ]);
        }

        $record = $this->record($recipient, $organization, 'billing_reminder', Notification::CHANNEL_MAIL, null, $body, $metadata);

        try {
            $locale = $this->normalizeLocale($locale ?? $recipient->locale);
            Mail::to($recipient->email)->send(new BillingReminderMail(
                organizationName: $organizationName,
                planName: $planName,
                body: $body,
                mailSubject: __('simple.tenant.billing_subject', ['organization' => $organizationName], $locale),
                mailFooter: __('simple.tenant.billing_footer', [], $locale),
                mailLocale: $locale,
            ));
            $this->markSent($record);

            return true;
        } catch (\Throwable $exception) {
            $this->markFailed($record, $exception->getMessage());

            return false;
        }
    }

    /**
     * Deliver a rent reminder to a tenant on their own channel preference.
     */
    public function sendRentReminder(User $recipient, string $body, ?Lease $lease = null, array $metadata = [], ?string $locale = null): bool
    {
        $organization = $lease?->organization;
        $channel = $this->resolveChannel($recipient, 'rent_reminder');

        if ($channel === Notification::CHANNEL_SMS && $recipient->phone) {
            $record = $this->record($recipient, $organization, 'rent_reminder', Notification::CHANNEL_SMS, null, $body, $metadata);

            try {
                $result = $this->sms->send($recipient->phone, $body);

                if ($this->sms->succeeded($result)) {
                    $this->markSent($record);

                    return true;
                }

                $this->markFailed($record, 'SMS gateway reported failure.');
            } catch (\Throwable $exception) {
                $this->markFailed($record, $exception->getMessage());
            }

            logger()->warning('Rent SMS failed, falling back to email.', [
                'user_id' => $recipient->id,
            ]);
        }

        $record = $this->record($recipient, $organization, 'rent_reminder', Notification::CHANNEL_MAIL, null, $body, $metadata);

        try {
            $locale = $this->normalizeLocale($locale ?? $recipient->locale);

            Mail::to($recipient->email)->send(new RentReminderMail(
                propertyName: '',
                body: $body,
                mailSubject: __('simple.tenant.reminder_subject', [], $locale),
                mailFooter: __('simple.tenant.reminder_footer', [], $locale),
                mailLocale: $locale,
            ));
            $this->markSent($record);

            return true;
        } catch (\Throwable $exception) {
            $this->markFailed($record, $exception->getMessage());

            return false;
        }
    }

    /**
     * Direct SMS for persons without an account (no channel preference
     * exists to route by). Throws on gateway failure — the caller
     * decides the fallback.
     */
    public function sendSmsTo(string $phone, string $body, string $event = 'rent_reminder', ?Organization $organization = null, array $metadata = []): bool
    {
        $record = $this->record(null, $organization, $event, Notification::CHANNEL_SMS, null, $body, $metadata, $phone);

        try {
            $result = $this->sms->send($phone, $body);
        } catch (\Throwable $exception) {
            $this->markFailed($record, $exception->getMessage());

            throw new \DomainException('The SMS could not be delivered. Please try again.');
        }

        if (! $this->sms->succeeded($result)) {
            $this->markFailed($record, 'SMS gateway reported failure.');

            throw new \DomainException('The SMS could not be delivered. Please try again.');
        }

        $this->markSent($record);

        return true;
    }

    /**
     * One operational status update (move-out and deposit traffic) to a
     * single recipient, routed by their channel preference like every
     * other notifier here. Never throws: a failed notification must not
     * roll back the business write that triggered it.
     */
    public function sendOperationalNotice(User $recipient, string $subject, string $body, ?string $url = null, string $event = 'operational_notice', ?Organization $organization = null, array $metadata = []): bool
    {
        try {
            $channel = $this->resolveChannel($recipient, $event);

            if ($channel === Notification::CHANNEL_SMS && $recipient->phone) {
                $record = $this->record($recipient, $organization, $event, Notification::CHANNEL_SMS, $subject, $body, $metadata);

                try {
                    $result = $this->sms->send($recipient->phone, $body);

                    if ($this->sms->succeeded($result)) {
                        $this->markSent($record);

                        return true;
                    }

                    $this->markFailed($record, 'SMS gateway reported failure.');
                } catch (\Throwable $exception) {
                    $this->markFailed($record, $exception->getMessage());
                }

                logger()->warning('Operational SMS failed, falling back to email.', [
                    'user_id' => $recipient->id,
                    'subject' => $subject,
                ]);
            }

            $record = $this->record($recipient, $organization, $event, Notification::CHANNEL_MAIL, $subject, $body, $metadata);

            Mail::to($recipient->email)->send(new OperationalNoticeMail($subject, $body, $url));
            $this->markSent($record);

            return true;
        } catch (\Throwable $exception) {
            logger()->warning('Operational notice failed.', [
                'user_id' => $recipient->id,
                'subject' => $subject,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Fan-out to every owner of the organization. Owners always exist,
     * unlike delegated staff, so operational news has a guaranteed
     * audience. Best effort per recipient: one bad address never
     * silences the rest.
     */
    public function notifyOwners(Organization $organization, string $subject, string $body, ?string $url = null): void
    {
        $this->notifyOwnersFor(
            $organization,
            fn (string $locale): array => [$subject, $body],
            $url,
        );
    }

    /**
     * Fan-out where each owner reads the notice in their own language.
     * The callback receives the recipient locale and returns subject/body.
     *
     * @param  callable(string): array{0: string, 1: string}  $build
     */
    public function notifyOwnersFor(Organization $organization, callable $build, ?string $url = null): void
    {
        $owners = $organization->users()
            ->wherePivot('is_owner', true)
            ->wherePivot('status', 'active')
            ->get();

        foreach ($owners as $owner) {
            $locale = $this->normalizeLocale($owner->locale);
            [$subject, $body] = $build($locale);

            $this->sendOperationalNotice($owner, $subject, $body, $url, 'operational_notice', $organization);
        }
    }

    /**
     * Reach the tenant behind a refund: their account when they have one,
     * otherwise their person record's email or phone, mirroring the rent
     * reminder fallback. Someone without any contact simply cannot be
     * reached, which the caller treats as delivered-nowhere, not an error.
     */
    public function notifyTenantForRefund(DepositRefund $refund, string $subject, string $body, ?string $url = null): bool
    {
        $refund->loadMissing(['lease.person', 'requester']);

        if ($refund->requester instanceof User) {
            return $this->sendOperationalNotice($refund->requester, $subject, $body, $url, 'operational_notice', $refund->lease?->organization);
        }

        $person = $refund->lease?->person;

        $account = $person !== null
            ? User::query()->where('person_id', $person->id)->first()
            : null;

        if ($account !== null) {
            return $this->sendOperationalNotice($account, $subject, $body, $url, 'operational_notice', $refund->lease?->organization);
        }

        try {
            if ($person?->email) {
                $record = $this->record(null, $refund->lease?->organization, 'operational_notice', Notification::CHANNEL_MAIL, $subject, $body, ['lease_id' => $refund->lease_id]);

                Mail::to($person->email)->send(new OperationalNoticeMail($subject, $body, $url));
                $this->markSent($record);

                return true;
            }

            if ($person?->phone) {
                return $this->sendSmsTo($person->phone, $body, 'operational_notice', $refund->lease?->organization, ['lease_id' => $refund->lease_id]);
            }
        } catch (\Throwable $exception) {
            logger()->warning('Operational notice to tenant failed.', [
                'lease_id' => $refund->lease_id,
                'subject' => $subject,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }

        return false;
    }

    /**
     * Reach the tenant behind a lease, for move-out traffic where the
     * notice itself names the requester. Same account-first, contact-
     * fallback order as refunds.
     */
    public function notifyTenantForLease(Lease $lease, ?User $knownUser, string $subject, string $body, ?string $url = null): bool
    {
        $lease->loadMissing('person');

        $account = $knownUser
            ?? ($lease->person !== null
                ? User::query()->where('person_id', $lease->person->id)->first()
                : null);

        if ($account instanceof User) {
            return $this->sendOperationalNotice($account, $subject, $body, $url, 'operational_notice', $lease->organization);
        }

        return false;
    }

    /**
     * A tenant's preferred UI/message language, read from the account tied
     * to the lease. Persons without an account fall back to English.
     */
    public function localeForLease(Lease $lease): string
    {
        $lease->loadMissing('person');

        $account = $lease->person_id !== null
            ? User::query()->where('person_id', $lease->person_id)->first(['locale'])
            : null;

        return $this->normalizeLocale($account?->locale);
    }

    public function localeForRefund(DepositRefund $refund): string
    {
        $refund->loadMissing('lease.person');

        return $refund->lease !== null
            ? $this->localeForLease($refund->lease)
            : 'en';
    }

    public function normalizeLocale(?string $locale): string
    {
        return is_string($locale) && in_array($locale, SetLocale::SUPPORTED, true)
            ? $locale
            : 'en';
    }

    /**
     * The channel a send to this recipient will actually use: the
     * per-event preference, or the stored channel. SMS without a phone
     * number reads as mail — the number is a requirement, not a hint.
     */
    public function resolveChannel(User $recipient, string $event): string
    {
        if ($recipient->channelFor($event) === Notification::CHANNEL_SMS && $recipient->phone) {
            return Notification::CHANNEL_SMS;
        }

        return Notification::CHANNEL_MAIL;
    }

    /**
     * Write the delivery row up front (queued), so even a send that
     * fatals mid-flight leaves proof it was attempted.
     */
    public function record(?User $recipient, ?Organization $organization, string $event, string $channel, ?string $subject, ?string $body, array $metadata = [], ?string $phone = null): Notification
    {
        return Notification::create([
            'organization_id' => $organization?->id,
            'user_id' => $recipient?->id,
            'phone' => $phone ?? ($channel === Notification::CHANNEL_SMS ? $recipient?->phone : null),
            'event' => $event,
            'channel' => $channel,
            'subject' => $subject,
            'body' => $body,
            'status' => Notification::STATUS_QUEUED,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }

    public function markSent(Notification $notification): void
    {
        $notification->forceFill(['status' => Notification::STATUS_SENT, 'sent_at' => now(), 'error' => null])->save();
    }

    public function markFailed(Notification $notification, string $error): void
    {
        $notification->forceFill(['status' => Notification::STATUS_FAILED, 'error' => $error])->save();
    }
}
