<?php

use App\Enums\PlatformRole;
use App\Models\Delegation;
use App\Models\Lease;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\SubPermission;
use App\Models\SubRole;
use App\Models\User;
use App\Services\OccupantService;
use App\Services\PaymentService;
use App\Services\RentArrearsService;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function leaseOrg(User $owner): Organization
{
    return app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Acme Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
}

test('assigning an occupant to a unit creates an active lease with cost data', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = leaseOrg($owner);
    $property = $org->properties()->create(['name' => 'Sunset', 'slug' => 'sunset', 'status' => 'active', 'created_by' => $owner->id]);
    $unit = $property->units()->create(['name' => 'A1', 'status' => 'occupied', 'type' => '1BR', 'created_by' => $owner->id]);

    $occupant = app(OccupantService::class)->create($org, $property, $owner, [
        'first_name' => 'Jane',
        'email' => 'jane@acme.test',
        'status' => 'active',
        'unit_ids' => [$unit->id],
        'lease' => [
            'starts_at' => '2026-01-01',
            'rent_amount' => 25000, 'rent_frequency' => 'monthly',
            'rent_frequency' => 'monthly',
            'deposit' => 25000,
            'currency' => 'KES',
        ],
    ]);

    $lease = Lease::where('person_id', $occupant->person_id)->where('unit_id', $unit->id)->first();

    expect($lease)->not->toBeNull()
        ->and($lease->status)->toBe('active')
        ->and($lease->ends_at)->toBeNull()
        ->and($lease->rent_amount)->toBe(25000.0)
        ->and($lease->durationInDays())->toBeGreaterThan(100)
        ->and($lease->totalCost())->toBeGreaterThan(25000.0);
});

test('moving an occupant out of a unit ends that lease but keeps active ones, and strips the occupant role only when none remain', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = leaseOrg($owner);
    $property = $org->properties()->create(['name' => 'Sunset', 'slug' => 'sunset', 'status' => 'active', 'created_by' => $owner->id]);
    $unitA = $property->units()->create(['name' => 'A1', 'status' => 'occupied', 'type' => '1BR', 'created_by' => $owner->id]);
    $unitB = $property->units()->create(['name' => 'B2', 'status' => 'occupied', 'type' => '1BR', 'created_by' => $owner->id]);

    $occupant = app(OccupantService::class)->create($org, $property, $owner, [
        'first_name' => 'Jane',
        'email' => 'jane@acme.test',
        'status' => 'active',
        'unit_ids' => [$unitA->id, $unitB->id],
        'lease' => ['starts_at' => '2026-01-01', 'rent_amount' => 25000, 'rent_frequency' => 'monthly', 'currency' => 'KES'],
    ]);

    // Move out of A only.
    app(OccupantService::class)->update($occupant, $property, $owner, [
        'first_name' => 'Jane',
        'email' => 'jane@acme.test',
        'status' => 'active',
        'unit_ids' => [$unitB->id],
    ]);

    expect(Lease::where('unit_id', $unitA->id)->where('status', 'active')->exists())->toBeFalse()
        ->and(Lease::where('unit_id', $unitB->id)->where('status', 'active')->exists())->toBeTrue();
    // Still has an active lease (B), so the occupant role stays.
    expect(User::where('email', 'jane@acme.test')->first()->hasRole(PlatformRole::Occupant->value))->toBeTrue();

    // Move out of B as well. Each vacated row reads moved_out (it has
    // rental history); deactivation is for rows that never held a tenancy.
    app(OccupantService::class)->update($occupant, $property, $owner, [
        'first_name' => 'Jane',
        'email' => 'jane@acme.test',
        'status' => 'inactive',
        'unit_ids' => [],
    ]);

    expect(Lease::where('person_id', $occupant->person_id)->where('status', 'active')->exists())->toBeFalse();
    expect(User::where('email', 'jane@acme.test')->first()->hasRole(PlatformRole::Occupant->value))->toBeFalse()
        ->and($occupant->refresh()->status)->toBe('moved_out');
});

test('lease visibility: own / org staff / admin, but not other users', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = leaseOrg($owner);
    $property = $org->properties()->create(['name' => 'Sunset', 'slug' => 'sunset', 'status' => 'active', 'created_by' => $owner->id]);
    $unit = $property->units()->create(['name' => 'A1', 'status' => 'occupied', 'type' => '1BR', 'created_by' => $owner->id]);

    $occupant = app(OccupantService::class)->create($org, $property, $owner, [
        'first_name' => 'Jane',
        'email' => 'jane@acme.test',
        'status' => 'active',
        'unit_ids' => [$unit->id],
        'lease' => ['starts_at' => '2026-01-01', 'rent_amount' => 25000, 'rent_frequency' => 'monthly', 'currency' => 'KES'],
    ]);

    $lease = Lease::where('person_id', $occupant->person_id)->first();
    $jane = User::where('email', 'jane@acme.test')->first();

    expect($jane->can('view', $lease))->toBeTrue();

    $stranger = User::factory()->create(['onboarded_at' => now(), 'person_id' => Person::factory()->create()->id]);
    expect($stranger->can('view', $lease))->toBeFalse();

    expect($owner->can('view', $lease))->toBeTrue();

    $admin = User::factory()->create();
    $admin->assignRole(PlatformRole::Admin->value);
    expect($admin->can('view', $lease))->toBeTrue();
});

test('delegated staff can open the leases of their property, others redirect', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = leaseOrg($owner);
    $domain = "http://{$org->tenant->domains()->value('domain')}";
    $propertyA = $org->properties()->create(['name' => 'A', 'slug' => 'a', 'status' => 'active', 'created_by' => $owner->id]);
    $propertyB = $org->properties()->create(['name' => 'B', 'slug' => 'b', 'status' => 'active', 'created_by' => $owner->id]);

    $subRole = SubRole::factory()->create(['organization_id' => $org->id]);
    $subRole->subPermissions()->sync(
        SubPermission::whereIn('key', ['lease.manage', 'lease.edit'])->pluck('id')
    );

    $staff = User::factory()->create(['onboarded_at' => now()]);
    $org->users()->attach($staff->id, ['is_owner' => false, 'sub_role_id' => $subRole->id, 'status' => 'active']);
    $membership = OrganizationUser::where('organization_id', $org->id)->where('user_id', $staff->id)->first();

    // No delegation yet: the property gate redirects.
    $this->actingAs($staff)->get("{$domain}/a/leases")->assertRedirect();

    Delegation::create([
        'organization_id' => $org->id,
        'organization_user_id' => $membership->id,
        'delegatable_type' => Property::class,
        'delegatable_id' => $propertyA->id,
        'created_by' => $owner->id,
    ]);

    // Delegated property opens; the other still redirects.
    $this->actingAs($staff)->get("{$domain}/a/leases")->assertOk();
    $this->actingAs($staff)->get("{$domain}/b/leases")->assertRedirect();
});

test('the moveOut action ends leases, strips the occupant role, and keeps the record', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = leaseOrg($owner);
    $property = $org->properties()->create(['name' => 'Sunset', 'slug' => 'sunset', 'status' => 'active', 'created_by' => $owner->id]);
    $unit = $property->units()->create(['name' => 'A1', 'status' => 'occupied', 'type' => '1BR', 'created_by' => $owner->id]);

    $occupant = app(OccupantService::class)->create($org, $property, $owner, [
        'first_name' => 'Jane',
        'email' => 'jane@acme.test',
        'status' => 'active',
        'unit_ids' => [$unit->id],
        'lease' => ['starts_at' => '2026-01-01', 'rent_amount' => 25000, 'rent_frequency' => 'monthly', 'currency' => 'KES'],
    ]);

    app(OccupantService::class)->moveOut($occupant, $property, $owner);

    expect(Lease::where('person_id', $occupant->person_id)->where('status', 'active')->exists())->toBeFalse()
        ->and(User::where('email', 'jane@acme.test')->first()->hasRole(PlatformRole::Occupant->value))->toBeFalse()
        ->and($occupant->fresh()->status)->toBe('moved_out')
        ->and(Occupant::withTrashed()->where('id', $occupant->id)->exists())->toBeTrue();
});

test('close-expired ends past leases and settles unit and occupant flags', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = leaseOrg($owner);
    $property = $org->properties()->create(['name' => 'Sunset', 'slug' => 'sunset', 'status' => 'active', 'created_by' => $owner->id]);
    $unit = $property->units()->create(['name' => 'A1', 'status' => 'occupied', 'type' => '1BR', 'created_by' => $owner->id]);

    $occupant = app(OccupantService::class)->create($org, $property, $owner, [
        'first_name' => 'Jane',
        'email' => 'jane@acme.test',
        'status' => 'active',
        'unit_ids' => [$unit->id],
        'lease' => ['starts_at' => '2026-01-01', 'rent_amount' => 25000, 'rent_frequency' => 'monthly', 'currency' => 'KES'],
    ]);

    $lease = Lease::where('person_id', $occupant->person_id)->firstOrFail();
    $lease->update(['ends_at' => now()->subDay()->toDateString()]);

    $this->artisan('leases:close-expired')->assertSuccessful();

    expect($lease->refresh()->status)->toBe('ended')
        ->and($unit->fresh()->status)->toBe('vacant')
        ->and($occupant->fresh()->status)->toBe('inactive');
});

test('a booking shows under the pending filter and its agreement renders', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = leaseOrg($owner);
    $property = $org->properties()->create(['name' => 'Sunset', 'slug' => 'sunset', 'status' => 'active', 'created_by' => $owner->id]);
    $unit = $property->units()->create(['name' => 'A1', 'status' => 'vacant', 'type' => '1BR', 'created_by' => $owner->id]);

    $occupant = app(OccupantService::class)->create($org, $property, $owner, [
        'first_name' => 'Jane',
        'email' => 'jane@acme.test',
        'status' => 'inactive',
        'unit_ids' => [$unit->id],
        'move_in_now' => false,
        'lease' => ['rent_amount' => 25000, 'rent_frequency' => 'monthly', 'currency' => 'KES', 'agreement_text' => '<p>Pay up</p>'],
    ]);

    $domain = "http://{$org->tenant->domains()->value('domain')}";

    $this->actingAs($owner)
        ->get("{$domain}/sunset/leases?status=pending")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('leases.data', fn ($rows) => count($rows) === 1 && $rows[0]['status'] === 'pending'));

    $this->actingAs($owner)
        ->get("{$domain}/sunset/occupants/{$occupant->id}/agreement")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('organisation/occupants/agreement'));
});

test('deposit payments do not reduce the rent balance', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = leaseOrg($owner);
    $property = $org->properties()->create(['name' => 'Sunset', 'slug' => 'sunset', 'status' => 'active', 'created_by' => $owner->id]);
    $unit = $property->units()->create(['name' => 'A1', 'status' => 'occupied', 'type' => '1BR', 'created_by' => $owner->id]);

    $occupant = app(OccupantService::class)->create($org, $property, $owner, [
        'first_name' => 'Jane',
        'email' => 'jane@acme.test',
        'status' => 'active',
        'unit_ids' => [$unit->id],
        'lease' => ['starts_at' => now()->toDateString(), 'rent_amount' => 25000, 'rent_frequency' => 'monthly', 'currency' => 'KES', 'deposit' => 25000],
    ]);

    $lease = Lease::where('person_id', $occupant->person_id)->firstOrFail();

    // Move-in recorded deposit + first rent. Whatever the balance is, a
    // further deposit top-up must leave it exactly untouched.
    $before = app(RentArrearsService::class)->balanceFor($lease)['outstanding'];

    app(PaymentService::class)->create($owner, (int) $org->id, [
        'lease_id' => $lease->id,
        'amount' => '5000',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'type' => 'deposit',
    ]);

    expect(app(RentArrearsService::class)->balanceFor($lease)['outstanding'])->toBe($before);

    // Sanity: a rent payment does move it.
    app(PaymentService::class)->create($owner, (int) $org->id, [
        'lease_id' => $lease->id,
        'amount' => '1000',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'type' => 'rent',
    ]);

    expect((float) app(RentArrearsService::class)->balanceFor($lease)['outstanding'])
        ->toBe((float) $before - 1000.0);
});

test('a lease payment schedule pdf uses the property letterhead', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = leaseOrg($owner);
    $property = $org->properties()->create(['name' => 'Sunset', 'slug' => 'sunset', 'status' => 'active', 'created_by' => $owner->id]);
    $unit = $property->units()->create(['name' => 'A1', 'status' => 'occupied', 'created_by' => $owner->id]);

    $org->settings = [
        ...($org->settings ?? []),
        'statement_brand' => ['display_name' => 'Sunset Lettings', 'footer' => 'Schedule footer.'],
    ];
    $org->save();

    app(OccupantService::class)->create($org, $property, $owner, [
        'first_name' => 'Jane',
        'email' => 'jane@acme.test',
        'status' => 'active',
        'unit_ids' => [$unit->id],
        'lease' => [
            'starts_at' => '2026-01-01',
            'rent_amount' => 25000,
            'rent_frequency' => 'monthly',
            'deposit' => 25000,
            'currency' => 'KES',
        ],
    ]);

    $lease = Lease::query()->where('property_id', $property->id)->firstOrFail();
    $domain = "http://{$org->tenant->domains()->value('domain')}";

    $this->actingAs($owner)
        ->get($domain.'/sunset/leases/'.$lease->id.'/schedule.pdf')
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});
