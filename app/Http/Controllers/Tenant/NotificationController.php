<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notification centre: what was sent to this user, newest first, with
 * read state. Scoped to the current organization like every other
 * tenant listing.
 */
class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $notifications = Notification::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'event', 'channel', 'subject', 'body', 'status', 'error', 'read_at', 'sent_at', 'created_at']);

        $rows = $notifications
            ->map(fn (Notification $notification): array => [
                'id' => $notification->id,
                'event' => $notification->event,
                'event_label' => ucwords(str_replace('_', ' ', $notification->event)),
                'channel' => $notification->channel,
                'subject' => $notification->subject,
                'body' => $notification->body,
                'status' => $notification->status,
                'read' => $notification->read_at !== null,
                'sent_at' => $notification->sent_at?->toDateTimeString(),
                'created_at' => $notification->created_at?->toDateTimeString(),
            ])
            ->all();

        return Inertia::render('organisation/notifications/index', [
            'notifications' => $rows,
            'unread_count' => $notifications->whereNull('read_at')->count(),
        ]);
    }

    public function read(Request $request, Notification $notification): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_unless(
            $organization !== null
            && $notification->organization_id === $organization->id
            && $notification->user_id === $request->user()->id,
            404,
        );

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        Notification::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'All notifications marked as read.',
        ]);

        return back();
    }
}
