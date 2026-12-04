<?php

use App\Models\Delegation;
use App\Models\Lease;
use App\Models\LeaseAdditionalCharge;
use App\Models\MeterReading;
use App\Models\MeterService;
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
use Illuminate\Http\UploadedFile;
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

test('editing a reading recomputes later readings and their charges', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    $property = meterRoundProperty($organization, $owner, 'Meter Court');
    [$unit, $lease] = meterRoundLease($organization, $property, $owner, 'M-1', 'Alice');

    $this->actingAs($owner)->post(meterRoundUrl($organization, '/meter-readings'), [
        'name' => 'Water',
        'read_on' => now()->subDays(2)->toDateString(),
        'rows' => [['lease_id' => $lease->id, 'unit_id' => $unit->id, 'current_reading' => '100', 'rate' => '10']],
    ])->assertRedirect();

    $this->actingAs($owner)->post(meterRoundUrl($organization, '/meter-readings'), [
        'name' => 'Water',
        'read_on' => now()->subDay()->toDateString(),
        'rows' => [['lease_id' => $lease->id, 'unit_id' => $unit->id, 'current_reading' => '150', 'rate' => '10']],
    ])->assertRedirect();

    $first = MeterReading::where('lease_id', $lease->id)->orderBy('read_on')->firstOrFail();
    $second = MeterReading::where('lease_id', $lease->id)->orderByDesc('read_on')->firstOrFail();

    $this->actingAs($owner)
        ->put(meterRoundUrl($organization, '/meter-readings/'.$first->id), [
            'current_reading' => '120',
            'rate' => '10',
            'read_on' => $first->read_on->toDateString(),
            'is_reset' => false,
        ])
        ->assertRedirect();

    $first->refresh();
    $second->refresh();

    expect($first->amount)->toBe('1200.00')
        ->and($second->previous_reading)->toBe('120.00')
        ->and($second->consumption)->toBe('30.00')
        ->and($second->amount)->toBe('300.00')
        ->and($second->charge->amount)->toBe('300.00');
});

test('deleting a reading removes its charge and recomputes later rows', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    $property = meterRoundProperty($organization, $owner, 'Meter Court');
    [$unit, $lease] = meterRoundLease($organization, $property, $owner, 'M-1', 'Alice');

    foreach ([['-2 days', '100'], ['-1 day', '150']] as [$offset, $current]) {
        $this->actingAs($owner)->post(meterRoundUrl($organization, '/meter-readings'), [
            'name' => 'Water',
            'read_on' => now()->modify($offset)->toDateString(),
            'rows' => [['lease_id' => $lease->id, 'unit_id' => $unit->id, 'current_reading' => $current, 'rate' => '10']],
        ])->assertRedirect();
    }

    $first = MeterReading::where('lease_id', $lease->id)->orderBy('read_on')->firstOrFail();
    $second = MeterReading::where('lease_id', $lease->id)->orderByDesc('read_on')->firstOrFail();
    $firstChargeId = $first->lease_additional_charge_id;

    $this->actingAs($owner)
        ->delete(meterRoundUrl($organization, '/meter-readings/'.$first->id), [
            'password' => 'password',
        ])
        ->assertRedirect();

    $second->refresh();

    expect(MeterReading::whereKey($first->id)->exists())->toBeFalse()
        ->and(LeaseAdditionalCharge::whereKey($firstChargeId)->exists())->toBeFalse()
        ->and($second->previous_reading)->toBe('0.00')
        ->and($second->amount)->toBe('1500.00');
});

test('a meter replacement accepts a lower reading', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    $property = meterRoundProperty($organization, $owner, 'Meter Court');
    [$unit, $lease] = meterRoundLease($organization, $property, $owner, 'M-1', 'Alice');

    $this->actingAs($owner)->post(meterRoundUrl($organization, '/meter-readings'), [
        'name' => 'Water',
        'read_on' => now()->subDays(2)->toDateString(),
        'rows' => [['lease_id' => $lease->id, 'unit_id' => $unit->id, 'current_reading' => '100', 'rate' => '10']],
    ])->assertRedirect();

    $this->actingAs($owner)->post(meterRoundUrl($organization, '/meter-readings'), [
        'name' => 'Water',
        'read_on' => now()->subDay()->toDateString(),
        'rows' => [[
            'lease_id' => $lease->id,
            'unit_id' => $unit->id,
            'current_reading' => '20',
            'rate' => '10',
            'is_reset' => true,
        ]],
    ])->assertRedirect();

    $replacement = MeterReading::where('lease_id', $lease->id)->orderByDesc('read_on')->firstOrFail();

    expect($replacement->is_reset)->toBeTrue()
        ->and($replacement->previous_reading)->toBe('0.00')
        ->and($replacement->amount)->toBe('200.00');
});

test('service defaults can be edited and deactivated', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    meterRoundProperty($organization, $owner, 'Meter Court');
    $water = MeterService::where('organization_id', $organization->id)->where('name', 'Water')->firstOrFail();
    $gas = MeterService::where('organization_id', $organization->id)->where('name', 'Gas')->firstOrFail();

    $this->actingAs($owner)
        ->put(meterRoundUrl($organization, '/meter-services'), [
            'services' => [
                [
                    'id' => $water->id,
                    'name' => 'Water',
                    'unit_of_measure' => 'm3',
                    'default_rate' => '50',
                    'is_active' => true,
                ],
                [
                    'id' => $gas->id,
                    'name' => 'Gas',
                    'unit_of_measure' => 'm3',
                    'default_rate' => '75',
                    'is_active' => false,
                ],
            ],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($water->fresh()->default_rate)->toBe('50.00')
        ->and($water->fresh()->unit_of_measure)->toBe('m3')
        ->and($gas->fresh()->is_active)->toBeFalse();
});

test('a property override changes the effective default rate', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    $property = meterRoundProperty($organization, $owner, 'Meter Court');
    meterRoundLease($organization, $property, $owner, 'M-1', 'Alice');
    $water = MeterService::where('organization_id', $organization->id)->where('name', 'Water')->firstOrFail();

    $this->actingAs($owner)
        ->put(meterRoundUrl($organization, '/meter-services/overrides'), [
            'property_id' => $property->id,
            'services' => [[
                'meter_service_id' => $water->id,
                'unit_of_measure' => 'm3',
                'default_rate' => '25',
            ]],
        ])
        ->assertRedirect();

    $this->actingAs($owner)
        ->get(meterRoundUrl($organization, '/meter-readings'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('property_services.'.$property->id, fn ($rows) => collect($rows)
                ->firstWhere('name', 'Water')['default_rate'] === '25.00'
                && collect($rows)->firstWhere('name', 'Water')['unit_of_measure'] === 'm3'));
});

test('the csv template and export use the effective round values', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    $property = meterRoundProperty($organization, $owner, 'Meter Court');
    [$unit, $lease] = meterRoundLease($organization, $property, $owner, 'M-1', 'Alice');

    $template = $this->actingAs($owner)
        ->get(meterRoundUrl($organization, '/meter-readings/template?name=Water'))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8')
        ->streamedContent();

    expect($template)->toContain('unit_id,lease_id,unit,property')
        ->and($template)->toContain('M-1');

    $this->actingAs($owner)->post(meterRoundUrl($organization, '/meter-readings'), [
        'name' => 'Water',
        'read_on' => now()->toDateString(),
        'rows' => [['lease_id' => $lease->id, 'unit_id' => $unit->id, 'current_reading' => '30', 'rate' => '10']],
    ])->assertRedirect();

    $export = $this->actingAs($owner)
        ->get(meterRoundUrl($organization, '/meter-readings/export?name=Water'))
        ->assertOk()
        ->streamedContent();

    expect($export)->toContain('Water')
        ->and($export)->toContain('30.00');
});

test('a csv import creates readings and reports row errors', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    $property = meterRoundProperty($organization, $owner, 'Meter Court');
    [$unit, $lease] = meterRoundLease($organization, $property, $owner, 'M-1', 'Alice');

    $csv = "unit_id,lease_id,current_reading,rate,is_reset\n{$unit->id},{$lease->id},40,10,0\n";
    $file = UploadedFile::fake()->createWithContent('round.csv', $csv);

    $this->actingAs($owner)
        ->post(meterRoundUrl($organization, '/meter-readings/import'), [
            'name' => 'Water',
            'read_on' => now()->toDateString(),
            'file' => $file,
        ])
        ->assertRedirect(meterRoundUrl($organization, '/meter-readings'));

    expect(MeterReading::count())->toBe(1);

    $bad = "unit_id,lease_id,current_reading,rate,is_reset\n{$unit->id},{$lease->id},20,10,0\n";
    $badFile = UploadedFile::fake()->createWithContent('bad.csv', $bad);

    $response = $this->actingAs($owner)
        ->post(meterRoundUrl($organization, '/meter-readings/import'), [
            'name' => 'Water',
            'read_on' => now()->addDay()->toDateString(),
            'file' => $badFile,
        ])
        ->assertRedirect();

    $response->assertSessionHas('inertia.flash_data', fn (array $flash) => str_contains(
        (string) ($flash['import_errors'][0] ?? ''),
        'below',
    ));

    expect(MeterReading::count())->toBe(1);
});

test('a property override can deactivate a meter service', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    $property = meterRoundProperty($organization, $owner, 'Meter Court');
    meterRoundLease($organization, $property, $owner, 'M-1', 'Alice');
    $water = MeterService::where('organization_id', $organization->id)->where('name', 'Water')->firstOrFail();

    $this->actingAs($owner)
        ->put(meterRoundUrl($organization, '/meter-services/overrides'), [
            'property_id' => $property->id,
            'services' => [[
                'meter_service_id' => $water->id,
                'unit_of_measure' => null,
                'default_rate' => null,
                'is_active' => false,
            ]],
        ])
        ->assertRedirect();

    $this->actingAs($owner)
        ->get(meterRoundUrl($organization, '/meter-readings'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('property_services.'.$property->id, fn ($rows) => collect($rows)
                ->firstWhere('name', 'Water')['is_active'] === false));
});

test('a multi-service csv imports valid rows and reports partial failures', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    $property = meterRoundProperty($organization, $owner, 'Meter Court');
    [$unit, $lease] = meterRoundLease($organization, $property, $owner, 'M-1', 'Alice');

    $water = MeterService::where('organization_id', $organization->id)->where('name', 'Water')->firstOrFail();
    $electricity = MeterService::where('organization_id', $organization->id)->where('name', 'Electricity')->firstOrFail();

    $csv = "service,unit_id,lease_id,current_reading,rate,is_reset\n"
        ."Water,{$unit->id},{$lease->id},100.00,50.00,0\n"
        ."Electricity,{$unit->id},{$lease->id},200.00,20.00,0\n"
        ."Water,{$unit->id},{$lease->id},90.00,50.00,0\n";

    $response = $this->actingAs($owner)
        ->post(meterRoundUrl($organization, '/meter-readings/import'), [
            'name' => 'Water',
            'read_on' => '2026-01-15',
            'file' => UploadedFile::fake()->createWithContent('round.csv', $csv),
        ])
        ->assertRedirect();

    $response->assertSessionHas('inertia.flash_data', fn (array $flash) => str_contains(
        (string) ($flash['import_errors'][0] ?? ''),
        'Water',
    ));

    expect(MeterReading::query()->where('name', 'Water')->count())->toBe(1)
        ->and(MeterReading::query()->where('name', 'Electricity')->count())->toBe(1);
});

test('the meter csv template includes every active service', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = meterRoundOrganization($owner);
    $property = meterRoundProperty($organization, $owner, 'Meter Court');
    meterRoundLease($organization, $property, $owner, 'M-1', 'Alice');

    $response = $this->actingAs($owner)
        ->get(meterRoundUrl($organization, '/meter-readings/template'))
        ->assertOk();

    $csv = $response->streamedContent();

    expect($csv)->toContain('service,unit_id,lease_id')
        ->and($csv)->toContain('Water')
        ->and($csv)->toContain('Electricity');
});
