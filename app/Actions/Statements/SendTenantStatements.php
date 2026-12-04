<?php

declare(strict_types=1);

namespace App\Actions\Statements;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\User;
use App\Services\DocumentSharing;
use App\Services\NotificationService;
use App\Services\Service;
use App\Services\TenantStatementService;

/**
 * Send the month's statement link to every active tenant who can receive
 * it. Account holders route by their channel preference; persons without an
 * account get SMS when they have a phone.
 */
class SendTenantStatements extends Service
{
    public function __construct(
        private TenantStatementService $statements,
        private NotificationService $notifications,
    ) {}

    /**
     * @return array{sent: int, skipped: int}
     */
    public function handle(User $actor, Organization $organization, int $year, int $month): array
    {
        $leases = Lease::query()
            ->whereIn('property_id', $organization->properties()->pluck('id'))
            ->where('status', 'active')
            ->with(['person', 'unit', 'property'])
            ->get();

        $sent = 0;
        $skipped = 0;

        foreach ($leases as $lease) {
            $person = $lease->person;

            if ($person === null) {
                $skipped++;

                continue;
            }

            $account = User::query()->where('person_id', $person->id)->first();

            if ($account === null && ! filled($person->phone)) {
                $skipped++;

                continue;
            }

            $statement = $this->statements->forLease($lease, $year, $month);
            $share = app(DocumentSharing::class)->forStatement($lease, $year, $month, $actor);
            $url = app(DocumentSharing::class)->url($share);
            $locale = $this->notifications->normalizeLocale($account?->locale);
            $subject = __('simple.statement.subject', ['month' => $statement['month_label']], $locale);
            $body = __('simple.statement.message', [
                'month' => $statement['month_label'],
                'currency' => $statement['currency'],
                'balance' => $statement['balance_now'],
                'url' => $url,
            ], $locale);

            if ($account !== null) {
                if ($this->notifications->sendOperationalNotice($account, $subject, $body, $url, 'operational_notice', $organization)) {
                    $sent++;
                } else {
                    $skipped++;
                }

                continue;
            }

            try {
                $this->notifications->sendSmsTo((string) $person->phone, "{$subject}: {$body}", 'operational_notice', $organization, [
                    'lease_id' => $lease->id,
                    'statement' => $statement['month_label'],
                ]);
                $sent++;
            } catch (\Throwable) {
                $skipped++;
            }
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }
}
