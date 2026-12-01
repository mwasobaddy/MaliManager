<?php

namespace App\Actions\Digest;

use App\Enums\AiFeature;
use App\Mail\OrgDigestMail;
use App\Models\Expense;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Unit;
use App\Models\User;
use App\Services\Service;
use App\Support\Ai\AiGateway;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Prism\Prism\Facades\Prism;

/**
 * One organization's weekly digest: portfolio numbers plus an AI
 * narrative when a credential resolves, emailed to owners and
 * maintenance managers. Numbers always send — the narrative is the
 * only part that needs AI, so an unconfigured org still gets its week
 * in figures.
 */
class SendWeeklyDigest extends Service
{
    public function __construct(private AiGateway $gateway) {}

    /**
     * @return array{sent: int}
     */
    public function handle(Organization $organization): array
    {
        $since = now()->subDays(7);
        $numbers = $this->weeklyNumbers($organization, $since);
        $recipients = $this->recipientsFor($organization);

        if ($recipients->isEmpty()) {
            return ['sent' => 0];
        }

        // AI narrative only when a credential resolves for an owner
        // (platform default counts). Provider failure degrades to
        // numbers-only rather than cancelling the digest.
        $narrative = null;
        $owner = $recipients->first(fn (User $user) => $user->isOwnerOf($organization));

        if ($owner) {
            $credential = $this->gateway->resolve($owner, AiFeature::AskData, $organization);

            if ($credential) {
                $narrative = $this->narrative($credential, $owner, $numbers);
            }
        }

        $sent = 0;

        foreach ($recipients as $recipient) {
            $record = Notification::create([
                'organization_id' => $organization->id,
                'user_id' => $recipient->id,
                'event' => 'weekly_digest',
                'channel' => Notification::CHANNEL_MAIL,
                'subject' => "Your weekly MaliManager digest — {$organization->name}",
                'body' => null,
                'status' => Notification::STATUS_QUEUED,
            ]);

            try {
                Mail::to($recipient->email)->send(
                    new OrgDigestMail($organization, $numbers, $narrative),
                );
                $record->forceFill(['status' => Notification::STATUS_SENT, 'sent_at' => now()])->save();
                $sent++;
            } catch (\Throwable $exception) {
                $record->forceFill(['status' => Notification::STATUS_FAILED, 'error' => $exception->getMessage()])->save();
            }
        }

        return ['sent' => $sent];
    }

    /**
     * @return array<string, int|float>
     */
    private function weeklyNumbers(Organization $organization, $since): array
    {
        $now = now();
        $weekAgo = $since;
        $prevStart = $since->copy()->subDays(7);

        $leasesThis = Lease::where('organization_id', $organization->id)
            ->where('starts_at', '>=', $weekAgo);
        $leasesPrev = Lease::where('organization_id', $organization->id)
            ->whereBetween('starts_at', [$prevStart, $weekAgo]);
        $ended = Lease::where('organization_id', $organization->id)
            ->where('ends_at', '>=', $weekAgo);

        $expenses = Expense::where('organization_id', $organization->id)
            ->where('spent_on', '>=', $weekAgo->toDateString());
        $expensesPrev = Expense::where('organization_id', $organization->id)
            ->whereBetween('spent_on', [$prevStart->toDateString(), $weekAgo->toDateString()]);

        $maintenance = MaintenanceRequest::where('organization_id', $organization->id)
            ->where('created_at', '>=', $weekAgo);
        $maintenancePrev = MaintenanceRequest::where('organization_id', $organization->id)
            ->whereBetween('created_at', [$prevStart, $weekAgo]);

        // Occupancy snapshot across all properties.
        $totalUnits = Unit::query()
            ->whereHas('property', fn ($query) => $query
                ->where('organization_id', $organization->id))
            ->count();
        $occupiedUnits = Unit::query()
            ->whereHas('property', fn ($query) => $query
                ->where('organization_id', $organization->id))
            ->where('status', 'occupied')
            ->count();

        // Expiring leases within 60 days.
        $expiring = Lease::where('organization_id', $organization->id)
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->whereBetween('ends_at', [$now->toDateString(), $now->copy()->addDays(60)->toDateString()])
            ->count();

        return [
            'leases_started' => $leasesThis->count(),
            'leases_started_prev' => $leasesPrev->count(),
            'leases_ended' => $ended->count(),
            'expenses_total' => round((float) $expenses->sum('amount'), 2),
            'expenses_count' => $expenses->count(),
            'expenses_total_prev' => round((float) $expensesPrev->sum('amount'), 2),
            'maintenance_opened' => $maintenance->count(),
            'maintenance_opened_prev' => $maintenancePrev->count(),
            'maintenance_resolved' => (clone $maintenance)->where('status', 'resolved')->count(),
            'urgent_open' => MaintenanceRequest::where('organization_id', $organization->id)
                ->whereIn('status', ['opened', 'assigned', 'in_progress'])
                ->where('priority', 'urgent')
                ->count(),
            'units_total' => $totalUnits,
            'units_occupied' => $occupiedUnits,
            'expiring_leases_60d' => $expiring,
        ];
    }

    private function narrative($credential, User $user, array $numbers): ?string
    {
        $startedAt = microtime(true);

        try {
            $response = Prism::text()
                ->using($credential->prismProvider(), $credential->model)
                ->usingProviderConfig($credential->requestConfig())
                ->withSystemPrompt(
                    'You write a short executive summary (3-4 sentences) of a weekly '
                    .'property management digest for an owner. The numbers include '
                    .'*_prev keys for LAST week — call out notable week-over-week changes, '
                    .'mention occupancy (units_occupied of units_total) and any leases '
                    .'expiring within 60 days. Flag anything concerning and suggest one '
                    .'action if warranted.',
                )
                ->withPrompt('This week\'s numbers (with *_prev for last week): '.json_encode($numbers))
                ->asText();

            $this->gateway->log(
                $credential,
                $user,
                AiFeature::AskData,
                promptTokens: $response->usage->promptTokens,
                completionTokens: $response->usage->completionTokens,
                durationMs: (int) ((microtime(true) - $startedAt) * 1000),
            );

            return $response->text;
        } catch (\Throwable $e) {
            $this->gateway->log(
                $credential,
                $user,
                AiFeature::AskData,
                status: 'error',
                error: $e->getMessage(),
            );

            return null;
        }
    }

    /**
     * Owners plus staff holding the maintenance.manage sub-permission.
     *
     * @return Collection<int, User>
     */
    private function recipientsFor(Organization $organization): Collection
    {
        return User::query()
            ->whereHas('organizations', fn ($query) => $query
                ->whereKey($organization->id)
                ->where('organization_user.status', 'active'))
            ->get()
            ->filter(function (User $user) use ($organization) {
                if ($user->isOwnerOf($organization)) {
                    return true;
                }

                $membership = $user->membershipFor($organization);

                return $membership?->sub_role_id
                    && $membership->subRole->subPermissions()
                        ->pluck('key')
                        ->contains('maintenance.manage');
            })
            ->values();
    }
}
