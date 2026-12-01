<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Notifications\UpdateNotificationPreferences;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateNotificationPreferencesRequest;
use App\Models\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One user's per-event channel preferences: rent reminders by SMS,
 * digests by email, and so on. The service falls back to the stored
 * channel for events left on automatic.
 */
class NotificationPreferenceController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/notifications', [
            'events' => Notification::EVENTS,
            'preferences' => $request->user()->notification_preferences ?? [],
        ]);
    }

    public function update(UpdateNotificationPreferencesRequest $request, UpdateNotificationPreferences $update): RedirectResponse
    {
        $update->handle($request->user(), $request->preferences());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Notification preferences saved.',
        ]);

        return back();
    }
}
