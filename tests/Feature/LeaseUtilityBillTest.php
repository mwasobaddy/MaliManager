<?php

use App\Models\Lease;
use App\Models\LeaseAdditionalCharge;
use App\Models\Organization;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\User;
use App\Services\RentArrearsService;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function billProperty(User $owner): array
{
    $org = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Bill Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
    $property = $org->properties()->create([
        'name' => 'Bill Block',
        'slug' => 'bill-block',
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    foreach (['A1', 'A2', 'A3'] as $i => $name) {
        $unit = $property->units()->create(['name' => $name, 'status' => 'occupied', 'created_by' => $owner->id]);
        Lease::create([
            'person_id' => Person::create(['first_name' => 'Tenant'.$i, 'last_name' => 'Test'])->id,
            'organization_id' => $org->id,
            'property_id' => $property->id,
            'unit_id' => $unit->id,
            'starts_at' => '2026-01-01',
            'rent_amount' => '10000.00',
            'rent_frequency' => 'monthly',
            'currency' => 'KES',
            'status' => 'active',
        ]);
    }
    $property->units()->create(['name' => 'A9', 'status' => 'vacant', 'created_by' => $owner->id]);

    return [$org, $property];
}

function billPostUrl(Organization $org, Property $property): string
{
    return "http://{$org->tenant->domains()->value('domain')}/{$property->slug}/leases/utility-bill";
}

test('owner splits a utility bill equally with the vacancy reported', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = billProperty($owner);

    $this->actingAs($owner)
        ->from(billPostUrl($org, $property))
        ->post(billPostUrl($org, $property), [
            'name' => 'Water — November',
            'mode' => 'equal',
            'total' => '6000.00',
            'currency' => 'KES',
        ])
        ->assertRedirect();

    $extras = LeaseAdditionalCharge::where('organization_id', $org->id)->get();
    expect($extras)->toHaveCount(3)
        ->and((float) $extras->sum('amount'))->toBe(6000.00)
        ->and($extras->pluck('kind')->unique()->all())->toBe(['one_time']);
});

test('staff without lease.manage cannot post a utility bill', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = billProperty($owner);

    $agent = User::factory()->create(['onboarded_at' => now()]);
    $org->users()->attach($agent->id, [
        'sub_role_id' => $org->subRoles()->where('slug', 'agent')->first()->id,
        'status' => 'active',
    ]);

    $this->actingAs($agent)
        ->from(billPostUrl($org, $property))
        ->post(billPostUrl($org, $property), [
            'name' => 'Water — November',
            'mode' => 'equal',
            'total' => '6000.00',
        ])
        ->assertRedirect();
    assertErrorToast();

    expect(LeaseAdditionalCharge::where('organization_id', $org->id)->count())->toBe(0);
});

test('posted bills land in the utility bucket of arrears', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = billProperty($owner);
    $lease = Lease::where('organization_id', $org->id)->first();

    $this->actingAs($owner)->post(billPostUrl($org, $property), [
        'name' => 'Water — November',
        'mode' => 'equal',
        'total' => '6000.00',
        'currency' => 'KES',
    ]);

    $balance = app(RentArrearsService::class)->balanceFor($lease->fresh());

    expect($balance['expected_utility'])->toBe('2000.00')
        ->and($balance['outstanding'])->toBe(bcadd($balance['expected'], '2000.00', 2));
});

test('fixed extras accrue once per elapsed period', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = billProperty($owner);
    $lease = Lease::where('organization_id', $org->id)->first();
    $lease->update(['starts_at' => today()->startOfMonth()->toDateString()]);

    LeaseAdditionalCharge::create([
        'organization_id' => $org->id,
        'lease_id' => $lease->id,
        'name' => 'Garbage',
        'kind' => 'fixed',
        'amount' => '500.00',
        'currency' => 'KES',
        'is_active' => true,
        'created_by' => $owner->id,
    ]);
    LeaseAdditionalCharge::where('lease_id', $lease->id)
        ->update(['created_at' => today()->startOfMonth()]);

    $balance = app(RentArrearsService::class)->balanceFor($lease->fresh());

    expect($balance['expected_utility'])->toBe('500.00');
});

test('leases index rows carry the utility split', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = billProperty($owner);

    $this->actingAs($owner)->post(billPostUrl($org, $property), [
        'name' => 'Water — November',
        'mode' => 'equal',
        'total' => '6000.00',
        'currency' => 'KES',
    ]);

    $this->actingAs($owner)->get("http://{$org->tenant->domains()->value('domain')}/{$property->slug}/leases")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('leases.data', 3)
            ->where('leases.data.0.expected_utility', '2000.00'));
});
