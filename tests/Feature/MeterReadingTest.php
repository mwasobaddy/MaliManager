<?php

use App\Models\Delegation;
use App\Models\Lease;
use App\Models\MeterReading;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\User;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function meterRoundOrganization(User $owner): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Meter Rentals',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => 'simple',
        'currency' => 'KES',
    ]);
    $organization->save();

    return $organization;
}

function meterRoundUrl(Organization $organization, string $path): string
{
    return 'http://'.$organization->tenant->domains()->value('domain').$path;
}

function meterRoundProperty(Organization $organization, User $owner, string $name): Property
{
    return $organization->properties()->create([
        'name' => $name,
        'slug' => Str::slug($name).'-'.$organization->id,
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
}

function meterRoundLease(Organization $organization, Property $property, User $owner, string $unitName, string $tenantName): array
{
    $unit = $property->units()->create([
        'name' => $unitName,
        'status' => 'occupied',
        'rent_amount' => 12000,
        'rent_frequency' => 'monthly',
        'created_by' => $owner->id,
    ]);

    $person = Person::create([
        'first_name' => $tenantName,
        'last_name' => 'Tenant',
        'phone' => '+254722100200',
        'status' => 'active',
    ]);

    $occupant = Occupant::create([
        'organization_id' => $organization->id,
        'person_id' => $person->id,
        'status' => 'active',
    ]);
    $occupant->units()->attach($unit->id, ['created_by' => $owner->id]);

    $lease = Lease::create([
        'person_id' => $person->id,
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'occupant_id' => $occupant->id,
        'rent_amount' => 12000,
        'rent_frequency' => 'monthly',
        'currency' => 'KES',
        'starts_at' => now()->subMonth()->toDateString(),
        'status' => 'active',
    ]);

    return [$unit, $lease];
}

test('a meter round creates one-time charges and reading history for many units', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    $property = meterRoundProperty($organization, $owner, 'Meter Court');
    [$unitA, $leaseA] = meterRoundLease($organization, $property, $owner, 'M-1', 'Alice');
    [$unitB, $leaseB] = meterRoundLease($organization, $property, $owner, 'M-2', 'Bob');

    $this->actingAs($owner)
        ->post(meterRoundUrl($organization, '/meter-readings'), [
            'name' => 'Water',
            'read_on' => now()->toDateString(),
            'rows' => [
                ['lease_id' => $leaseA->id, 'unit_id' => $unitA->id, 'current_reading' => '130', 'rate' => '50'],
                ['lease_id' => $leaseB->id, 'unit_id' => $unitB->id, 'current_reading' => '180', 'rate' => '50'],
            ],
        ])
        ->assertRedirect(meterRoundUrl($organization, '/meter-readings'));

    expect(MeterReading::count())->toBe(2);

    $readingA = MeterReading::where('lease_id', $leaseA->id)->firstOrFail();

    expect($readingA->previous_reading)->toBe('0.00')
        ->and($readingA->current_reading)->toBe('130.00')
        ->and($readingA->consumption)->toBe('130.00')
        ->and($readingA->amount)->toBe('6500.00')
        ->and($readingA->charge)->not->toBeNull();

    $this->actingAs($owner)
        ->get(meterRoundUrl($organization, '/meter-readings?unit='.$unitA->id))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/meter-readings')
            ->has('history', 1)
            ->where('history.0.unit_name', 'M-1')
            ->where('history.0.amount', '6500.00'));
});

test('the next reading starts from the previous one and duplicates are refused', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    $property = meterRoundProperty($organization, $owner, 'Meter Court');
    [$unit, $lease] = meterRoundLease($organization, $property, $owner, 'M-1', 'Alice');

    $payload = fn (string $current) => [
        'name' => 'Water',
        'read_on' => now()->toDateString(),
        'rows' => [
            ['lease_id' => $lease->id, 'unit_id' => $unit->id, 'current_reading' => $current, 'rate' => '50'],
        ],
    ];

    $this->actingAs($owner)->post(meterRoundUrl($organization, '/meter-readings'), $payload('130'))->assertRedirect();

    $this->actingAs($owner)
        ->post(meterRoundUrl($organization, '/meter-readings'), $payload('150'))
        ->assertRedirect();
    assertErrorToast();

    expect(MeterReading::count())->toBe(1);
});

test('a caretaker cannot record a reading outside their delegated property', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    $mine = meterRoundProperty($organization, $owner, 'Mine');
    $other = meterRoundProperty($organization, $owner, 'Other');
    [, $otherLease] = meterRoundLease($organization, $other, $owner, 'O-1', 'Other');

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
        'delegatable_id' => $mine->id,
        'created_by' => $owner->id,
    ]);

    $this->actingAs($caretaker)
        ->post(meterRoundUrl($organization, '/meter-readings'), [
            'name' => 'Water',
            'read_on' => now()->toDateString(),
            'rows' => [
                ['lease_id' => $otherLease->id, 'unit_id' => $otherLease->unit_id, 'current_reading' => '50', 'rate' => '20'],
            ],
        ])
        ->assertNotFound();

    expect(MeterReading::count())->toBe(0);
});
