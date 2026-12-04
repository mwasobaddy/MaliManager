<?php

namespace App\Actions\Tenants;

use App\Actions\Organizations\RegisterC2bUrls;
use App\Models\Organization;
use App\Models\Tenant;
use App\Services\Service;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Concierge enterprise provisioning (ops-run, idempotent): creates the
 * isolated database, runs tenant migrations into it, and attaches a
 * validated custom domain. Safe to rerun — finished steps report as
 * skipped and nothing is rebuilt.
 *
 * Query routing to the dedicated database is a follow-up slice: until
 * then the isolated database stays migrated and ready while traffic
 * serves from the shared database.
 */
class ProvisionEnterpriseTenancy extends Service
{
    /**
     * @return array{ok: bool, steps: list<array{label: string, ok: bool, detail: string}>}
     */
    public function handle(Organization $organization, ?string $domain = null): array
    {
        $tenant = $organization->tenant;
        abort_if($tenant === null, 422, 'The organization has no tenancy record.');

        $steps = [];
        $ok = true;

        // The canonical name mirrors stancl's default generator
        // (DatabaseConfig: prefix + tenant key + suffix) so create,
        // migrate, and verify all agree on one database. The app model
        // deliberately does not implement TenantWithDatabase: unprovisioned
        // tenants must never look like they own a database.
        $database = (string) config('tenancy.database.prefix', 'tenant')
            .$tenant->getTenantKey()
            .(string) config('tenancy.database.suffix', '');

        if ($this->databaseExists($database)) {
            $steps[] = ['label' => 'Isolated database', 'ok' => true, 'detail' => "{$database} already exists"];
        } elseif (! $this->supportsDedicatedDatabases()) {
            $steps[] = ['label' => 'Isolated database', 'ok' => false, 'detail' => 'Requires a MySQL connection'];
            $ok = false;
        } else {
            DB::statement('CREATE DATABASE IF NOT EXISTS `'.$database.'`');
            $steps[] = ['label' => 'Isolated database', 'ok' => true, 'detail' => "{$database} created"];
        }

        if ($ok && $this->supportsDedicatedDatabases()) {
            // The global DatabaseTenancyBootstrapper stays off (single-DB is
            // the default), so tenants:migrate would run against the central
            // database. Migrate the new database on an explicit connection.
            config(['database.connections.provision_tenant' => array_merge(
                config('database.connections.mysql'),
                ['database' => $database],
            )]);

            try {
                Artisan::call('migrate', ['--database' => 'provision_tenant', '--force' => true]);
                $steps[] = ['label' => 'Tenant migrations', 'ok' => true, 'detail' => 'up to date'];
            } finally {
                DB::purge('provision_tenant');
            }
        }

        if ($domain !== null && $domain !== '') {
            $check = $this->validateDomain($organization, $domain);

            if (! $check['ok']) {
                $steps[] = ['label' => 'Custom domain', 'ok' => false, 'detail' => $check['reason']];
                $ok = false;
            } else {
                $tenant->domains()->updateOrCreate(['domain' => $check['domain']]);
                $steps[] = ['label' => 'Custom domain', 'ok' => true, 'detail' => $check['domain']];
            }
        }

        if ($ok) {
            $this->writeProvisionedState($tenant, $database);
        }

        if ($ok && $domain !== null && $domain !== '' && $organization->mpesaSetting?->isConfigured()) {
            $registration = app(RegisterC2bUrls::class)->handle($organization->fresh());
            $steps[] = [
                'label' => 'C2B callback URLs',
                'ok' => $registration['ok'],
                'detail' => $registration['message'],
            ];
        }

        return ['ok' => $ok, 'steps' => $steps];
    }

    /**
     * Verify existing provisioning without changing anything.
     *
     * @return array{ok: bool, steps: list<array{label: string, ok: bool, detail: string}>}
     */
    public function verify(Organization $organization): array
    {
        $tenant = $organization->tenant;
        abort_if($tenant === null, 422, 'The organization has no tenancy record.');

        $data = $this->readProvisionedState($tenant);
        $database = $data['provisioned_database'] ?? null;
        $steps = [];
        $ok = true;

        if (! is_string($database) || ! $this->databaseExists($database)) {
            $steps[] = ['label' => 'Isolated database', 'ok' => false, 'detail' => 'missing'];

            return ['ok' => false, 'steps' => $steps];
        }

        $steps[] = ['label' => 'Isolated database', 'ok' => true, 'detail' => $database];

        $domains = $tenant->domains()->pluck('domain')->all();
        $custom = array_values(array_filter($domains, fn (string $domain): bool => ! str_ends_with($domain, (string) config('tenancy.subdomain_base'))));

        $steps[] = ['label' => 'Custom domains', 'ok' => true, 'detail' => $custom === [] ? 'none attached' : implode(', ', $custom)];

        return ['ok' => $ok, 'steps' => $steps];
    }

    /**
     * @return array{ok: bool, domain: string, reason: string}
     */
    public function validateDomain(Organization $organization, string $domain): array
    {
        $domain = strtolower(trim($domain));

        if ($domain === '' || filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            return ['ok' => false, 'domain' => $domain, 'reason' => 'Not a valid hostname.'];
        }

        $base = strtolower((string) config('tenancy.subdomain_base', 'malimanager.test'));
        $central = array_map(strtolower(...), array_merge(
            (array) config('tenancy.central_domains', []),
            [$base, 'central.'.$base],
        ));

        if (in_array($domain, $central, true) || str_ends_with($domain, '.'.$base)) {
            return ['ok' => false, 'domain' => $domain, 'reason' => 'Reserved: use a domain outside the platform.'];
        }

        $taken = Tenant::query()
            ->whereHas('domains', fn ($query) => $query->where('domain', $domain))
            ->where('id', '!=', $organization->tenant_id)
            ->exists();

        if ($taken) {
            return ['ok' => false, 'domain' => $domain, 'reason' => 'Already attached to another tenant.'];
        }

        return ['ok' => true, 'domain' => $domain, 'reason' => ''];
    }

    protected function supportsDedicatedDatabases(): bool
    {
        return DB::getDriverName() === 'mysql';
    }

    /**
     * Tenant state, read and written as explicit JSON through the query
     * builder: Eloquent attribute handling on the tenancy row is
     * unreliable for this column, and provisioning state must round-trip
     * exactly.
     *
     * @return array<string, mixed>
     */
    protected function readProvisionedState(Tenant $tenant): array
    {
        $raw = DB::table('tenants')->where('id', $tenant->getTenantKey())->value('data');

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }

        return is_array($raw) ? $raw : [];
    }

    protected function writeProvisionedState(Tenant $tenant, string $database): void
    {
        $data = array_merge($this->readProvisionedState($tenant), [
            'provisioned_database' => $database,
            'provisioned_at' => now()->toDateTimeString(),
        ]);

        DB::table('tenants')->where('id', $tenant->getTenantKey())->update(['data' => json_encode($data)]);
    }

    protected function databaseExists(string $database): bool
    {
        if (! $this->supportsDedicatedDatabases()) {
            return false;
        }

        return (bool) DB::selectOne('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?', [$database]);
    }
}
