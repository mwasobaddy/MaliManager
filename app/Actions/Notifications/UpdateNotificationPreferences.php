<?php

namespace App\Actions\Notifications;

use App\Models\Notification;
use App\Models\User;
use App\Services\Service;

/**
 * Stores one user's per-event channel preferences. Unknown events and
 * channels are dropped, never stored: a stale form must not silence
 * anyone, and the service falls back to the stored channel for gaps.
 *
 * @param  array<string, string>  $preferences
 */
class UpdateNotificationPreferences extends Service
{
    public function handle(User $user, array $preferences): User
    {
        $clean = [];

        foreach ($preferences as $event => $channel) {
            if (! in_array($event, Notification::EVENTS, true)) {
                continue;
            }

            if (! in_array($channel, ['auto', 'mail', 'sms'], true)) {
                continue;
            }

            $clean[$event] = $channel;
        }

        $user->forceFill(['notification_preferences' => $clean === [] ? null : $clean]);
        $this->save($user);

        return $user;
    }
}
