<?php

namespace App\Actions\BoardPack;

use App\Mail\BoardPackMail;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Services\Reporting\ReportService;
use App\Services\Service;
use App\Services\StatementBrandingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/**
 * Builds and sends one organization's board pack: collection, arrears,
 * and P&L over the cadence window, rendered to PDF and mailed to owners
 * plus managing staff. Best effort per recipient; the sent stamp only
 * advances when at least one copy went out.
 */
class SendBoardPack extends Service
{
    public function __construct(private StatementBrandingService $branding) {}

    /**
     * @return array{organization: string, sent: int, period: string}
     */
    public function handle(Organization $organization): array
    {
        $frequency = $this->frequency($organization);

        abort_if($frequency === 'off', 422, 'Board packs are off for this organization.');

        [$from, $to, $periodLabel] = $this->window($frequency);

        $service = new ReportService($organization->id);

        $datasets = [
            'collection' => $service->build('rent_collection', $from, $to),
            'ageing' => $service->build('arrears_ageing', null, null),
            'profit' => $service->build('property_pl', $from, $to),
        ];

        $pdf = Pdf::loadView('reports.board-pack', [
            'organizationName' => $organization->name,
            'periodLabel' => $periodLabel,
            'datasets' => $datasets,
            'branding' => $this->branding->forProperty($organization, null, true),
        ])->output();

        $sent = 0;

        foreach ($this->recipients($organization) as $email) {
            $record = Notification::create([
                'organization_id' => $organization->id,
                'user_id' => User::query()->where('email', $email)->value('id'),
                'event' => 'board_pack',
                'channel' => Notification::CHANNEL_MAIL,
                'subject' => "Board pack — {$organization->name} · {$periodLabel}",
                'body' => null,
                'status' => Notification::STATUS_QUEUED,
            ]);

            try {
                Mail::to($email)->send(new BoardPackMail($organization->name, $periodLabel, $pdf));
                $record->forceFill(['status' => Notification::STATUS_SENT, 'sent_at' => now()])->save();
                $sent++;
            } catch (\Throwable $exception) {
                $record->forceFill(['status' => Notification::STATUS_FAILED, 'error' => $exception->getMessage()])->save();
                logger()->warning('Board pack delivery failed.', [
                    'organization_id' => $organization->id,
                    'email' => $email,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if ($sent > 0) {
            $settings = $organization->settings ?? [];
            $settings['board_pack_last_sent'] = now()->toDateString();
            $organization->settings = $settings;
            $this->save($organization);
        }

        return ['organization' => $organization->name, 'sent' => $sent, 'period' => $periodLabel];
    }

    public function frequency(Organization $organization): string
    {
        $frequency = $organization->settings['board_pack_frequency'] ?? 'off';

        return in_array($frequency, ['weekly', 'monthly'], true) ? $frequency : 'off';
    }

    public function due(Organization $organization, ?CarbonImmutable $now = null): bool
    {
        if ($this->frequency($organization) === 'off') {
            return false;
        }

        $lastSent = $organization->settings['board_pack_last_sent'] ?? null;

        if ($lastSent === null) {
            return true;
        }

        $now ??= CarbonImmutable::now('Africa/Nairobi');

        return $this->frequency($organization) === 'weekly'
            ? $lastSent < $now->subDays(7)->toDateString()
            : CarbonImmutable::parse($lastSent)->format('Y-m') !== $now->format('Y-m');
    }

    /**
     * @return array{0: string, 1: string, 2: string} from, to, label
     */
    public function window(string $frequency): array
    {
        $to = now()->toDateString();

        if ($frequency === 'weekly') {
            return [now()->subDays(7)->toDateString(), $to, 'Last 7 days'];
        }

        return [now()->subDays(30)->toDateString(), $to, 'Last 30 days'];
    }

    /**
     * Owners plus managing staff (any report module key), active only.
     *
     * @return list<string>
     */
    public function recipients(Organization $organization): array
    {
        $ownerEmails = $organization->users()
            ->wherePivot('is_owner', true)
            ->wherePivot('status', 'active')
            ->pluck('users.email')
            ->all();

        $managerEmails = OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->where('is_owner', false)
            ->where('status', 'active')
            ->whereHas('subRole.subPermissions', fn ($query) => $query->whereIn('key', [
                'expense.manage',
                'maintenance.manage',
                'lease.manage',
                'occupant.manage',
            ]))
            ->with('user:id,email')
            ->get()
            ->map(fn (OrganizationUser $membership): ?string => $membership->user?->email)
            ->filter()
            ->all();

        return array_values(array_unique(array_merge($ownerEmails, $managerEmails)));
    }
}
