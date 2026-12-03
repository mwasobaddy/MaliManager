<?php

use App\Models\Delegation;
use App\Models\Lease;
use App\Models\LeaseAdditionalCharge;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\User;
use App\Services\TenantService;
use App\Support\AuthLanding;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function simpleOrganization(User $owner, string $mode = 'simple'): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Simple Rentals',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => $mode,
        'currency' => 'KES',
    ]);
    $organization->save();

    return $organization;
}

function simpleUrl(Organization $organization, string $path): string
{
    $domain = $organization->tenant->domains()->first()->domain;

    return "http://{$domain}{$path}";
}

function simpleProperty(Organization $organization, User $owner, string $name = 'Kahawa House'): Property
{
    return $organization->properties()->create([
        'name' => $name,
        'slug' => Str::slug($name),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
}

function simpleTenancy(Organization $organization, Property $property, string $unitName, float $rent, string $firstName = 'Daniel'): array
{
    $unit = $property->units()->create([
        'name' => $unitName,
        'status' => 'occupied',
        'rent_amount' => $rent,
        'rent_frequency' => 'monthly',
        'created_by' => $property->created_by,
    ]);

    $person = Person::create([
        'first_name' => $firstName,
        'last_name' => 'Otieno',
        'phone' => '+254722000002',
        'status' => 'active',
    ]);

    $occupant = Occupant::create([
        'organization_id' => $organization->id,
        'person_id' => $person->id,
        'status' => 'active',
    ]);

    $occupant->units()->attach($unit->id, ['created_by' => $property->created_by]);

    $lease = Lease::create([
        'person_id' => $person->id,
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'occupant_id' => $occupant->id,
        'starts_at' => now()->subMonths(2)->toDateString(),
        'rent_amount' => $rent,
        'rent_frequency' => 'monthly',
        'currency' => 'KES',
        'status' => 'active',
    ]);

    return [$unit, $lease, $occupant];
}

function simpleCaretaker(Organization $organization, Property $property, User $owner): User
{
    $caretaker = User::factory()->create(['onboarded_at' => now()]);
    $caretaker->organizations()->attach($organization->id, [
        'is_owner' => false,
        'sub_role_id' => $organization->subRoles()->where('slug', 'caretaker')->firstOrFail()->id,
        'status' => 'active',
    ]);

    $membership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $caretaker->id)
        ->firstOrFail();

    Delegation::create([
        'organization_id' => $organization->id,
        'organization_user_id' => $membership->id,
        'delegatable_type' => Property::class,
        'delegatable_id' => $property->id,
        'created_by' => $owner->id,
    ]);

    return $caretaker;
}

test('a simple organization lands on its own home, not the central dashboard', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    simpleProperty($organization, $owner);

    $landing = AuthLanding::for($owner, Request::create('/'));

    expect($landing)->toBe(simpleUrl($organization, '/overview'));
});

test('a pro organization keeps the existing landing behaviour', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner, 'pro');
    simpleProperty($organization, $owner);

    $landing = AuthLanding::for($owner, Request::create('/'));

    expect($landing)->toBe(route('dashboard'));
});

test('the simple home is a unit grid with this month money and status counts', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);

    [$unit, $lease] = simpleTenancy($organization, $property, 'A-1', 28000);

    Payment::create([
        'organization_id' => $organization->id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => '14000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
        'type' => 'rent',
    ]);

    $property->units()->create([
        'name' => 'A-2',
        'status' => 'vacant',
        'rent_amount' => 18000,
        'rent_frequency' => 'monthly',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->get(simpleUrl($organization, '/overview'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/home')
            ->where('show_totals', true)
            ->where('counts.partial', 1)
            ->where('counts.vacant', 1)
            ->where('total_units', 2)
            ->where('summary.collected', '14000.00')
            ->where('summary.expected', '28000.00')
            ->where('units.1.status', 'vacant')
            ->has('units', 2));
});

test('a caretaker lands on today with only their delegated work, never portfolio totals', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);
    simpleTenancy($organization, $property, 'B-1', 20000, 'Amina');

    $caretaker = simpleCaretaker($organization, $property, $owner);

    $this->actingAs($caretaker)
        ->get(simpleUrl($organization, '/overview'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/today')
            ->missing('summary.expected')
            ->where('collection_count', 1)
            ->has('collection', 1)
            ->where('handover', null)
            ->has('issue_properties', 1));
});

test('the tenant book lists active tenancies across houses', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $first = simpleProperty($organization, $owner, 'Kahawa House');
    $second = simpleProperty($organization, $owner, 'Ruiru House');

    simpleTenancy($organization, $first, 'A-1', 20000, 'Daniel');
    simpleTenancy($organization, $second, 'B-2', 25000, 'Amina');

    $this->actingAs($owner)
        ->get(simpleUrl($organization, '/tenants'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/tenants')
            ->has('tenants', 2)
            ->where('tenants.0.name', 'Amina Otieno'));
});

test('the tenant book search narrows by name', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);

    simpleTenancy($organization, $property, 'A-1', 20000, 'Daniel');
    simpleTenancy($organization, $property, 'A-2', 22000, 'Amina');

    $this->actingAs($owner)
        ->get(simpleUrl($organization, '/tenants?search=Daniel'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/tenants')
            ->has('tenants', 1)
            ->where('tenants.0.name', 'Daniel Otieno'));
});

test('a caretaker can print the receipt for a payment they recorded', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);
    [, $lease] = simpleTenancy($organization, $property, 'C-1', 18000);
    $caretaker = simpleCaretaker($organization, $property, $owner);

    $payment = Payment::create([
        'organization_id' => $organization->id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => '18000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
        'type' => 'rent',
    ]);

    $this->actingAs($caretaker)
        ->get(simpleUrl($organization, '/payments/'.$payment->id.'/receipt'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('organisation/payments/receipt')
            ->where('amount', '18000.00'));
});

test('the tenant book exposes vacant units and a move-out context', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);
    [, $lease, $occupant] = simpleTenancy($organization, $property, 'F-1', 21000);

    $property->units()->create([
        'name' => 'F-2',
        'status' => 'vacant',
        'rent_amount' => 17000,
        'rent_frequency' => 'monthly',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->get(simpleUrl($organization, '/tenants?move='.$occupant->id))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/tenants')
            ->where('move_context.name', 'Daniel Otieno')
            ->where('move_context.property_slug', $property->slug)
            ->has('move_context.leases', 1)
            ->where('move_context.leases.0.unit_name', 'F-1')
            ->where('move_context.leases.0.refund_filed', false)
            ->where('properties.0.units.0.name', 'F-2'));
});

test('a simple owner can add a house from the houses sheet', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);

    $this->actingAs($owner)
        ->post(simpleUrl($organization, '/properties'), [
            'name' => 'Mwiki Court',
            'city' => 'Kasarani',
        ])
        ->assertRedirect(simpleUrl($organization, '/properties'));

    expect($organization->properties()->where('name', 'Mwiki Court')->exists())->toBeTrue();
});

test('a simple tenant move-in does not fake the first rent payment', function () {
    $owner = User::factory()->create(['onboarded_at' => now(), 'password' => 'password']);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);

    $unit = $property->units()->create([
        'name' => 'D-1',
        'status' => 'vacant',
        'rent_amount' => 15000,
        'rent_frequency' => 'monthly',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->post(simpleUrl($organization, '/'.$property->slug.'/occupants'), [
            'first_name' => 'Mwikali',
            'phone' => '0712000009',
            'status' => 'active',
            'move_in_now' => 1,
            'record_move_in_payments' => 0,
            'unit_ids' => [$unit->id],
            'lease' => [
                'rent_amount' => '15000.00',
                'rent_frequency' => 'monthly',
                'currency' => 'KES',
                'rent_due_day' => 1,
            ],
        ])
        ->assertRedirect(simpleUrl($organization, '/tenants'));

    $lease = Lease::where('unit_id', $unit->id)->where('status', 'active')->firstOrFail();

    expect(Payment::where('lease_id', $lease->id)->count())->toBe(0)
        ->and($unit->fresh()->status)->toBe('occupied');
});

test('a simple owner can move a tenant out from the tenant book', function () {
    $owner = User::factory()->create(['onboarded_at' => now(), 'password' => 'password']);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);
    [$unit, $lease] = simpleTenancy($organization, $property, 'E-1', 19000);

    $this->actingAs($owner)
        ->post(simpleUrl($organization, '/'.$property->slug.'/occupants/'.$lease->occupant_id.'/move-out'), [
            'password' => 'password',
        ])
        ->assertRedirect(simpleUrl($organization, '/tenants'));

    expect($lease->fresh()->status)->toBe('ended')
        ->and($unit->fresh()->status)->toBe('vacant')
        ->and($lease->occupant->fresh()->status)->toBe('moved_out');
});

test('a simple owner can add a batch of units from the units sheet', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);

    $this->actingAs($owner)
        ->post(simpleUrl($organization, '/'.$property->slug.'/units/bulk'), [
            'units' => [
                ['name' => 'G-1', 'rent_amount' => '12000', 'rent_frequency' => 'monthly'],
                ['name' => 'G-2', 'rent_amount' => '14000', 'rent_frequency' => 'monthly'],
            ],
        ])
        ->assertRedirect(simpleUrl($organization, '/units'));

    expect($property->units()->whereIn('name', ['G-1', 'G-2'])->count())->toBe(2);
});

test('a fixed charge joins the home totals and the payment sheet', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);
    [, $lease, $occupant] = simpleTenancy($organization, $property, 'H-1', 20000);

    $this->actingAs($owner)
        ->post(simpleUrl($organization, '/charges'), [
            'unit_ids' => [$lease->unit_id],
            'name' => 'Water',
            'kind' => 'fixed',
            'amount' => '500.00',
            'currency' => 'KES',
        ])
        ->assertRedirect(simpleUrl($organization, '/overview'));

    expect(LeaseAdditionalCharge::where('lease_id', $lease->id)->where('name', 'Water')->exists())->toBeTrue();

    $this->actingAs($owner)
        ->get(simpleUrl($organization, '/overview'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/home')
            ->where('summary.expected', '20500.00')
            ->where('summary.outstanding', '60500.00')
            ->has('charge_units', 1));

    $this->actingAs($owner)
        ->get(simpleUrl($organization, '/overview?pay='.$lease->id))
        ->assertInertia(fn ($page) => $page
            ->where('payment_context.amount', '20500.00'));
});

test('a charge to a vacant unit is skipped', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);
    $unit = $property->units()->create([
        'name' => 'H-2',
        'status' => 'vacant',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->post(simpleUrl($organization, '/charges'), [
            'unit_ids' => [$unit->id],
            'name' => 'Garbage',
            'kind' => 'fixed',
            'amount' => '300.00',
        ])
        ->assertRedirect(simpleUrl($organization, '/overview'));

    expect(LeaseAdditionalCharge::count())->toBe(0);
});

test('the simple units page lists units and their tenants', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);
    simpleTenancy($organization, $property, 'J-1', 23000);

    $this->actingAs($owner)
        ->get(simpleUrl($organization, '/units'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/units')
            ->has('units', 1)
            ->where('units.0.tenant_name', 'Daniel Otieno'));
});

test('a metered charge is computed from the reading and rate', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);
    [, $lease] = simpleTenancy($organization, $property, 'K-1', 18000);

    $this->actingAs($owner)
        ->post(simpleUrl($organization, '/charges'), [
            'unit_ids' => [$lease->unit_id],
            'name' => 'Water',
            'kind' => 'metered',
            'previous_reading' => '100',
            'current_reading' => '130',
            'rate' => '50',
        ])
        ->assertRedirect(simpleUrl($organization, '/overview'));

    $charge = LeaseAdditionalCharge::where('lease_id', $lease->id)->firstOrFail();

    expect($charge->amount)->toBe('1500.00')
        ->and($charge->kind)->toBe('one_time')
        ->and($charge->meta['previous_reading'])->toBe('100')
        ->and($charge->meta['current_reading'])->toBe('130');
});

test('a charge can be paused, edited and deleted', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);
    [, $lease] = simpleTenancy($organization, $property, 'L-1', 18000);

    $this->actingAs($owner)->post(simpleUrl($organization, '/charges'), [
        'unit_ids' => [$lease->unit_id],
        'name' => 'Garbage',
        'kind' => 'fixed',
        'amount' => '300',
    ]);

    $charge = LeaseAdditionalCharge::where('lease_id', $lease->id)->firstOrFail();

    $this->actingAs($owner)
        ->put(simpleUrl($organization, '/charges/'.$charge->id), [
            'name' => 'Garbage collection',
            'amount' => '350',
            'kind' => 'fixed',
            'is_active' => false,
        ])
        ->assertRedirect();

    expect($charge->fresh()->is_active)->toBeFalse()
        ->and($charge->fresh()->name)->toBe('Garbage collection')
        ->and($charge->fresh()->amount)->toBe('350.00');

    $this->actingAs($owner)
        ->delete(simpleUrl($organization, '/charges/'.$charge->id))
        ->assertRedirect();

    expect(LeaseAdditionalCharge::whereKey($charge->id)->exists())->toBeFalse();
});

test('disabling simple_v2 returns the organization to the existing dashboard', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);
    simpleTenancy($organization, $property, 'A-1', 20000);

    $organization->settings = array_merge($organization->settings, [
        'simple_v2' => false,
    ]);
    $organization->save();

    $this->actingAs($owner)
        ->get(simpleUrl($organization, '/overview'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('organisation/dashboard'));
});

test('the home exposes a payment sheet context for an occupied unit', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);
    [, $lease] = simpleTenancy($organization, $property, 'A-1', 28000);

    $this->actingAs($owner)
        ->get(simpleUrl($organization, '/overview?pay='.$lease->id))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/home')
            ->where('payment_context.lease_id', $lease->id)
            ->where('payment_context.tenant_name', 'Daniel Otieno')
            ->where('payment_context.amount', '28000.00')
            ->where('payment_context.period_label', now()->format('F Y')));
});

test('recording a simple payment returns the receipt to the home sheet', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simpleOrganization($owner);
    $property = simpleProperty($organization, $owner);
    [, $lease] = simpleTenancy($organization, $property, 'A-1', 28000);

    $response = $this->actingAs($owner)->post(simpleUrl($organization, '/payments'), [
        'lease_id' => $lease->id,
        'amount' => '14000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'period_start' => now()->startOfMonth()->toDateString(),
        'period_end' => now()->endOfMonth()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
    ]);

    $response->assertRedirect();
    $location = (string) $response->headers->get('Location');

    expect($location)->toContain('/overview?receipt=');

    $this->actingAs($owner)
        ->get($location)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/home')
            ->where('receipt.tenant_name', 'Daniel Otieno')
            ->where('receipt.amount', '14000.00')
            ->where('receipt.unit_name', 'A-1')
            ->where('receipt.status', 'received'));
});
