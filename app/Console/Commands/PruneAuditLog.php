<?php

namespace App\Console\Commands;

use App\Models\Audit;
use App\Models\Organization;
use Illuminate\Console\Command;

/**
 * Retention with teeth: enterprise audit trails live seven years,
 * everything else (and the platform log) keeps 180 days. Deleting is
 * the only write the audit store allows — rows themselves are
 * append-only, so pruning is a scheduled decision, never an edit.
 */
class PruneAuditLog extends Command
{
    public const ENTERPRISE_DAYS = 2555;

    public const STANDARD_DAYS = 180;

    protected $signature = 'audit:prune';

    protected $description = 'Prune audit rows past their plan-tier retention window';

    public function handle(): int
    {
        $enterpriseTenantIds = Organization::query()
            ->whereHas('plan', fn ($query) => $query->where('slug', 'enterprise'))
            ->pluck('tenant_id')
            ->filter()
            ->all();

        $standardCutoff = now()->subDays(self::STANDARD_DAYS);
        $enterpriseCutoff = now()->subDays(self::ENTERPRISE_DAYS);

        // Standard tenants: 180 days. Platform rows (no tenant) are the
        // business record and keep the enterprise window.
        $standard = Audit::query()
            ->where('created_at', '<', $standardCutoff)
            ->whereNotNull('tenant_id')
            ->whereNotIn('tenant_id', $enterpriseTenantIds)
            ->delete();

        $enterprise = Audit::query()
            ->where('created_at', '<', $enterpriseCutoff)
            ->where(function ($query) use ($enterpriseTenantIds): void {
                $query->whereNull('tenant_id')->orWhereIn('tenant_id', $enterpriseTenantIds);
            })
            ->delete();

        $this->info("Audit prune: {$standard} standard rows, {$enterprise} enterprise/platform rows removed.");

        return self::SUCCESS;
    }
}
