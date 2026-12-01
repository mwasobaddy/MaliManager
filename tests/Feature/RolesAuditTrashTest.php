<?php

use App\Enums\SubPermissionKey;
use App\Models\Audit;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Property;
use App\Models\SubPermission;
use App\Models\SubRole;
use App\Models\Unit;
use App\Models\User;
use App\Services\TenantService;
use App\Support\DefaultSubRoles;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function ratOrg(User $owner, string $plan = 'free'): Organization
{
    return app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Rat Estates '.Str::random(4),
        plan: Plan::where('slug', $plan)->firstOrFail(),
    );
}

function ratUrl(Organization $organization, string $path): string
{
    $domain = $organization->tenant->domains()->firstOrCreate([
        'domain' => $organization->slug.'.rat.test',
    ]);

    return "http://{$domain->domain}{$path}";
}

function ratProperty(Organization $organization, User $owner): Property
{
    return $organization->properties()->create([
        'name' => 'Rat Block',
        'slug' => 'rat-block-'.Str::random(4),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
}

function ratStaff(Organization $organization, User $owner, array $keys): User
{
    $role = SubRole::create([
        'organization_id' => $organization->id,
        'name' => 'Rat Role '.Str::random(4),
        'slug' => 'rat-role-'.$organization->id.'-'.Str::random(4),
        'created_by' => $owner->id,
    ]);
    $role->subPermissions()->attach(SubPermission::whereIn('key', array_map(fn (SubPermissionKey $key): string => $key->value, $keys))->pluck('id'));

    $staff = User::factory()->create(['onboarded_at' => now()]);
    $organization->users()->attach($staff->id, ['sub_role_id' => $role->id, 'status' => 'active']);

    return $staff;
}

test('new organizations get an auditor role with read-only keys', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ratOrg($owner);

    $auditor = $organization->subRoles()->where('slug', DefaultSubRoles::AUDITOR)->firstOrFail();

    expect($auditor->subPermissions()->pluck('key')->sort()->values()->all())
        ->toBe([SubPermissionKey::AuditView->value, SubPermissionKey::BillingView->value]);
});

test('syncing bundles creates a missing auditor role without touching custom roles', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ratOrg($owner);

    $organization->subRoles()->where('slug', DefaultSubRoles::AUDITOR)->forceDelete();

    expect(DefaultSubRoles::syncBundlesFor($organization))->toBe(2);

    $auditor = $organization->subRoles()->where('slug', DefaultSubRoles::AUDITOR)->firstOrFail();

    expect($auditor->subPermissions()->count())->toBe(2);
});

test('finance staff with billing.view can read billing but cannot change it', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ratOrg($owner);
    ratProperty($organization, $owner);

    $finance = ratStaff($organization, $owner, [SubPermissionKey::BillingView]);

    $this->actingAs($finance)
        ->get(ratUrl($organization, '/billing'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('can_manage', false));

    $this->actingAs($finance)
        ->from(ratUrl($organization, '/billing'))
        ->put(ratUrl($organization, '/billing/payment-details'), [
            'paybill_number' => '522522',
            'account_reference' => 'X',
            'till_number' => null,
            'notes' => null,
        ])
        ->assertRedirect();

    expect($organization->fresh()->settings['payment_details'] ?? null)->toBeNull();
});

test('an auditor reads audit, exports, and reports but writes nothing', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ratOrg($owner);
    $property = ratProperty($organization, $owner);
    activity()->inLog('test')->causedBy($owner)->performedOn($property)->log('Probe entry');

    $auditor = ratStaff($organization, $owner, [SubPermissionKey::AuditView, SubPermissionKey::BillingView]);

    $this->actingAs($auditor)->get(ratUrl($organization, '/audit'))->assertOk();

    $export = $this->actingAs($auditor)->get(ratUrl($organization, '/audit/export'));
    $export->assertOk();
    expect($export->headers->get('X-Export-Signature'))->not->toBeNull();

    $this->actingAs($auditor)
        ->get(ratUrl($organization, '/audit/data'))
        ->assertOk()
        ->assertJsonPath('headers.0', 'Time');

    $this->actingAs($auditor)
        ->get(ratUrl($organization, '/reports/data?type=occupancy'))
        ->assertOk();

    // Read-only: creating a unit is refused.
    $this->actingAs($auditor)
        ->from(ratUrl($organization, "/units?property={$property->id}"))
        ->post(ratUrl($organization, "/{$property->slug}/units"), ['property_id' => $property->id, 'name' => 'Sneaky'])
        ->assertRedirect();

    expect($property->units()->where('name', 'Sneaky')->count())->toBe(0);
});

test('delegated staff soft-delete without a password but cannot permanently delete', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ratOrg($owner);
    $property = ratProperty($organization, $owner);
    $staff = ratStaff($organization, $owner, [SubPermissionKey::UnitManage, SubPermissionKey::UnitDelete]);

    $unit = $property->units()->create(['name' => 'S1', 'status' => 'vacant', 'created_by' => $staff->id]);

    // No password needed for the reversible archive.
    $this->actingAs($staff)
        ->delete(ratUrl($organization, "/units/{$unit->id}"))
        ->assertRedirect();

    expect($unit->fresh()->trashed())->toBeTrue();

    // Permanent deletion is owners only, even for the row's creator.
    $this->actingAs($staff)
        ->from(ratUrl($organization, '/trash'))
        ->delete(ratUrl($organization, '/trash/force'), [
            'module' => 'units',
            'ids' => [$unit->id],
            'password' => 'password',
        ])
        ->assertRedirect();

    expect(Unit::withTrashed()->find($unit->id)?->trashed())->toBeTrue();

    // The owner finishes the job with a password.
    $this->actingAs($owner)
        ->from(ratUrl($organization, '/trash'))
        ->delete(ratUrl($organization, '/trash/force'), [
            'module' => 'units',
            'ids' => [$unit->id],
            'password' => 'password',
        ])
        ->assertRedirect();

    expect(Unit::withTrashed()->find($unit->id))->toBeNull();
});

test('staff restore their own archived rows without a password', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ratOrg($owner);
    $property = ratProperty($organization, $owner);
    $staff = ratStaff($organization, $owner, [SubPermissionKey::UnitManage, SubPermissionKey::UnitDelete]);

    $unit = $property->units()->create(['name' => 'S2', 'status' => 'vacant', 'created_by' => $staff->id]);
    $unit->delete();

    $this->actingAs($staff)
        ->post(ratUrl($organization, '/trash/restore'), [
            'module' => 'units',
            'ids' => [$unit->id],
        ])
        ->assertRedirect();

    expect($unit->fresh()->trashed())->toBeFalse();
});

test('audit rows are append-only and the chain verifies', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ratOrg($owner);
    ratProperty($organization, $owner);

    activity()->inLog('test')->causedBy($owner)->log('First entry');
    activity()->inLog('test')->causedBy($owner)->log('Second entry');

    $first = Audit::query()->orderBy('id')->firstOrFail();

    expect($first->hash)->not->toBeNull()
        ->and($first->prev_hash)->not->toBeNull();

    // Updates and deletes are refused at the model level.
    expect($first->update(['description' => 'Rewritten']))->toBeFalse();
    expect(Audit::query()->whereKey($first->id)->first()->description)->not->toBe('Rewritten');

    $first->delete();

    expect(Audit::query()->whereKey($first->id)->exists())->toBeTrue();

    $this->artisan('audit:verify-chain')->assertSuccessful();

    // Tampering at the SQL level breaks the chain.
    DB::table('activity_log')->where('id', $first->id)->update(['description' => 'Forged']);

    $this->artisan('audit:verify-chain')->assertFailed();
});

test('retention keeps enterprise trails for seven years', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $free = ratOrg($owner);
    $enterprise = ratOrg($owner, 'enterprise');

    activity()->inLog('test')->causedBy($owner)->performedOn($free)->log('Free old');
    activity()->inLog('test')->causedBy($owner)->performedOn($enterprise)->log('Enterprise old');

    // Tenancy is ambient, not per-call: pin each row to its org and age
    // them past the standard window directly.
    $old = now()->subDays(200)->toDateTimeString();
    DB::table('activity_log')->where('description', 'Free old')->update(['tenant_id' => $free->tenant_id, 'created_at' => $old, 'updated_at' => $old]);
    DB::table('activity_log')->where('description', 'Enterprise old')->update(['tenant_id' => $enterprise->tenant_id, 'created_at' => $old, 'updated_at' => $old]);

    $this->artisan('audit:prune')->assertSuccessful();

    expect(Audit::query()->where('tenant_id', $free->tenant_id)->count())->toBe(0)
        ->and(Audit::query()->where('tenant_id', $enterprise->tenant_id)->count())->toBe(1);
});

test('signed export verifies and tampering fails verification', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ratOrg($owner);

    activity()->inLog('test')->causedBy($owner)->log('Signed entry');

    $response = $this->actingAs($owner)->get(ratUrl($organization, '/audit/export'));
    $response->assertOk();

    $signature = $response->headers->get('X-Export-Signature');

    expect($signature)->not->toBeNull();

    $path = tempnam(sys_get_temp_dir(), 'audit-export').'.csv';
    file_put_contents($path, $response->streamedContent());

    $this->artisan('audit:verify-export', ['file' => $path, '--signature' => $signature])->assertSuccessful();

    file_put_contents($path, $response->streamedContent().'forged row');

    $this->artisan('audit:verify-export', ['file' => $path, '--signature' => $signature])->assertFailed();

    unlink($path);
});
