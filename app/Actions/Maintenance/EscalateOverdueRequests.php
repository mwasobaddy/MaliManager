<?php

namespace App\Actions\Maintenance;

use App\Models\MaintenanceRequest;
use App\Services\NotificationService;
use App\Services\Service;
use Carbon\CarbonImmutable;

/**
 * Escalates open requests past their SLA deadline, one level per run up
 * to level 2: first the assignee is nudged, then the owners. Each level
 * notifies exactly once — the level rises, so a retry lands back on the
 * same record instead of re-pinging anyone.
 */
class EscalateOverdueRequests extends Service
{
    private const MAX_LEVEL = 2;

    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * @return array{escalated: int, at_level: array<int, int>}
     */
    public function handle(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $escalated = 0;
        $atLevel = [];

        MaintenanceRequest::query()
            ->whereIn('status', ['opened', 'assigned', 'in_progress'])
            ->whereNotNull('sla_due_at')
            ->where('sla_due_at', '<', $now->toDateTimeString())
            ->where('escalation_level', '<', self::MAX_LEVEL)
            ->orderBy('id')
            ->chunkById(200, function ($requests) use (&$escalated, &$atLevel): void {
                foreach ($requests as $request) {
                    $this->transaction(function () use ($request, &$escalated, &$atLevel): void {
                        $fresh = $request->fresh();

                        if ($fresh === null || ! in_array($fresh->status, ['opened', 'assigned', 'in_progress'], true) || $fresh->escalation_level >= self::MAX_LEVEL) {
                            return;
                        }

                        $fresh->forceFill([
                            'escalation_level' => $fresh->escalation_level + 1,
                            'escalated_at' => now(),
                            'acknowledged_at' => null,
                        ]);
                        $this->save($fresh);
                        $escalated++;
                        $atLevel[$fresh->escalation_level] = ($atLevel[$fresh->escalation_level] ?? 0) + 1;

                        $this->nudge($fresh->refresh());
                    });
                }
            });

        return ['escalated' => $escalated, 'at_level' => $atLevel];
    }

    private function nudge(MaintenanceRequest $request): void
    {
        $property = $request->property?->name ?? 'a property';
        $subject = "Maintenance SLA breached: {$request->title}";
        $body = "“{$request->title}” at {$property} is past its resolve-by ({$request->sla_due_at?->toDateTimeString()}). Escalation level {$request->escalation_level}.";

        if ($request->escalation_level <= 1 && $request->assignee !== null) {
            $this->notifications->sendOperationalNotice($request->assignee, $subject, $body);

            return;
        }

        if ($request->organization !== null) {
            $this->notifications->notifyOwners($request->organization, $subject, $body);
        }
    }
}
