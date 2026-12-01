<?php

namespace App\Console\Commands;

use App\Actions\Tenants\ProvisionEnterpriseTenancy;
use App\Models\Organization;
use Illuminate\Console\Command;

/**
 * Ops provisioning for the concierge enterprise tier: creates the
 * isolated database, runs tenant migrations, and attaches a validated
 * custom domain. Idempotent — rerunning a provisioned tenant only
 * verifies and reports. Query routing to the dedicated database lands
 * in a follow-up slice; until then the database stays migrated and
 * ready while traffic serves from the shared database.
 */
class ProvisionTenant extends Command
{
    protected $signature = 'tenant:provision {organization : Organization id} {--domain= : Custom domain to attach (e.g. rentals.acme.co.ke)} {--verify : Only verify existing provisioning}';

    protected $description = 'Provision an isolated database and custom domain for an enterprise tenant';

    public function handle(ProvisionEnterpriseTenancy $provision): int
    {
        $organization = Organization::query()->whereKey((int) $this->argument('organization'))->first();

        if ($organization === null) {
            $this->error('Organization not found.');

            return self::FAILURE;
        }

        if ((bool) $this->option('verify')) {
            $report = $provision->verify($organization);
        } else {
            $report = $provision->handle($organization, $this->option('domain'));
        }

        foreach ($report['steps'] as $step) {
            $this->line(($step['ok'] ? '  [OK] ' : '  [SKIP] ').$step['label'].($step['detail'] ? " — {$step['detail']}" : ''));
        }

        if ($report['ok']) {
            $this->info('Provisioning complete.');

            return self::SUCCESS;
        }

        $this->error('Provisioning incomplete — see steps above.');

        return self::FAILURE;
    }
}
