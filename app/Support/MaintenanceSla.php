<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Response and resolve time budgets per maintenance priority. Hours are
 * the house defaults; an organization overrides them through its
 * settings (`maintenance_sla: {urgent: {response_hours, resolve_hours}}`)
 * without a migration.
 */
class MaintenanceSla
{
    /**
     * @return array{response_hours: int, resolve_hours: int}
     */
    public static function policyFor(string $priority, ?array $settings = null): array
    {
        $override = $settings['maintenance_sla'][$priority] ?? null;

        if (is_array($override)) {
            return [
                'response_hours' => max(1, (int) ($override['response_hours'] ?? self::defaults($priority)['response_hours'])),
                'resolve_hours' => max(1, (int) ($override['resolve_hours'] ?? self::defaults($priority)['resolve_hours'])),
            ];
        }

        return self::defaults($priority);
    }

    /**
     * @return array{response_hours: int, resolve_hours: int}
     */
    private static function defaults(string $priority): array
    {
        return match ($priority) {
            'urgent' => ['response_hours' => 4, 'resolve_hours' => 24],
            'high' => ['response_hours' => 24, 'resolve_hours' => 72],
            'low' => ['response_hours' => 168, 'resolve_hours' => 720],
            default => ['response_hours' => 72, 'resolve_hours' => 168],
        };
    }

    public static function resolveDueAt(string $priority, CarbonImmutable $from, ?array $settings = null): CarbonImmutable
    {
        return $from->addHours(self::policyFor($priority, $settings)['resolve_hours']);
    }
}
