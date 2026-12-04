<?php

use App\Actions\Statements\CloseStatementPeriod;
use App\Enums\SubPermissionKey;
use App\Models\BankStatementLine;
use App\Models\Expense;
use App\Models\Lease;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\OwnerPayout;
use App\Models\OwnerPayoutImport;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\SubPermission;
use App\Models\SubRole;
use App\Models\User;
use App\Services\CombinedOwnerStatementService;
use App\Services\DocumentSharing;
use App\Services\OwnerStatementService;
use App\Services\OwnerStatementTermsService;
use App\Services\StatementBrandingService;
use App\Services\TenantService;
use App\Services\TenantStatementService;
use App\Support\StorageLayout;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function ownerStatementOrganization(User $owner, string $name = 'Owner Rentals'): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: $name,
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => 'simple',
        'currency' => 'KES',
    ]);
    $organization->save();

    return $organization;
}

function ownerStatementUrl(Organization $organization, string $path): string
{
    return 'http://'.$organization->tenant->domains()->value('domain').$path;
}

/**
 * @return array{0: Property, 1: Lease}
 */
function ownerStatementProperty(Organization $organization, User $owner, string $unitName = 'O-1'): array
{
    $property = $organization->properties()->create([
        'name' => 'Owner House '.$unitName,
        'slug' => Str::slug('Owner House '.$unitName).'-'.$organization->id,
        'address' => '12 Market Road',
        'city' => 'Nairobi',
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    $unit = $property->units()->create([
        'name' => $unitName,
        'status' => 'occupied',
        'rent_amount' => 10000,
        'rent_frequency' => 'monthly',
        'created_by' => $owner->id,
    ]);

    $person = Person::create([
        'first_name' => 'Owner',
        'last_name' => 'Tenant',
        'phone' => '+254722555666',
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
        'rent_amount' => 10000,
        'rent_frequency' => 'monthly',
        'rent_due_day' => 1,
        'currency' => 'KES',
        'starts_at' => '2026-01-01',
        'status' => 'active',
    ]);

    return [$property, $lease];
}

function ownerStatementPayment(Organization $organization, Lease $lease, string $amount, string $type, string $paidOn): Payment
{
    return Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => $amount,
        'currency' => 'KES',
        'paid_on' => $paidOn,
        'method' => 'cash',
        'status' => 'received',
        'type' => $type,
    ]);
}

test('an owner statement totals collections, expenses, net and arrears', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property, $lease] = ownerStatementProperty($organization, $owner);

    ownerStatementPayment($organization, $lease, '10000.00', 'rent', '2026-01-10');
    ownerStatementPayment($organization, $lease, '1500.00', 'utility', '2026-01-12');

    Expense::create([
        'organization_id' => $organization->id,
        'expenseable_type' => Property::class,
        'expenseable_id' => $property->id,
        'category' => 'maintenance',
        'amount' => '2000.00',
        'currency' => 'KES',
        'spent_on' => '2026-01-20',
        'status' => 'paid',
        'created_by' => $owner->id,
    ]);

    $statement = app(OwnerStatementService::class)->forProperty($organization, $property, 2026, 1);

    expect($statement['occupancy'])->toMatchArray(['units' => 1, 'occupied' => 1])
        ->and($statement['sections'])->toHaveCount(1)
        ->and($statement['sections'][0]['currency'])->toBe('KES')
        ->and($statement['sections'][0]['rent_collected'])->toBe('10000.00')
        ->and($statement['sections'][0]['utility_collected'])->toBe('1500.00')
        ->and($statement['sections'][0]['collected'])->toBe('11500.00')
        ->and($statement['sections'][0]['expenses'])->toBe('2000.00')
        ->and($statement['sections'][0]['net'])->toBe('9500.00')
        ->and($statement['sections'][0]['outstanding'])->toBe('0.00')
        ->and($statement['sections'][0]['tenants'][0]['rent_due'])->toBe('10000.00')
        ->and($statement['sections'][0]['tenants'][0]['paid'])->toBe('11500.00');
});

test('the owner statements page and shared pdf expose the month', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property, $lease] = ownerStatementProperty($organization, $owner);
    ownerStatementPayment($organization, $lease, '10000.00', 'rent', '2026-01-10');

    $this->actingAs($owner)
        ->get(ownerStatementUrl($organization, '/owner-statements?year=2026&month=1'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/owner-statements')
            ->has('statements', 1)
            ->where('statements.0.property.name', 'Owner House O-1')
            ->where('statements.0.sections.0.collected', '10000.00')
            ->where('statements.0.share_url', fn ($url) => str_contains($url, '/share/')));

    $share = app(DocumentSharing::class)
        ->forOwnerStatement($property, 2026, 1, $owner);

    $this->get(route('shared.documents.show', $share->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('shared/owner-statement')
            ->where('property.name', 'Owner House O-1')
            ->where('sections.0.net', '10000.00'));

    $this->get(route('shared.documents.pdf', $share->token))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('a property letterhead overrides the organization defaults', function () {
    Storage::fake('public');

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    $organization->forceFill(['phone' => '+254700000001', 'email' => 'hello@example.com'])->save();
    [$property, $lease] = ownerStatementProperty($organization, $owner);

    $this->actingAs($owner)
        ->put(ownerStatementUrl($organization, '/statements/branding'), [
            'target' => 'organization',
            'display_name' => 'Acme Property Care',
            'footer' => 'Questions? Call us.',
        ])
        ->assertRedirect();

    $this->actingAs($owner)
        ->put(ownerStatementUrl($organization, '/statements/branding'), [
            'target' => 'property',
            'property_id' => $property->id,
            'display_name' => 'Mwanzo Apartments',
            'address' => '12 Market Road, Nairobi',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 80),
        ])
        ->assertRedirect();

    $branding = app(StatementBrandingService::class)
        ->forProperty($organization->fresh(), $property->fresh());

    expect($branding['display_name'])->toBe('Mwanzo Apartments')
        ->and($branding['address'])->toBe('12 Market Road, Nairobi')
        ->and($branding['phone'])->toBe('+254700000001')
        ->and($branding['email'])->toBe('hello@example.com')
        ->and($branding['footer'])->toBe('Questions? Call us.')
        ->and($branding['logo_url'])->not->toBeNull();

    $files = Storage::disk('public')->files(StorageLayout::brandingPath($organization));
    expect($files)->toHaveCount(1);

    $statement = app(TenantStatementService::class)->forLease($lease->fresh(), 2026, 1);
    expect($statement['branding']['display_name'])->toBe('Mwanzo Apartments');
});

test('staff without property edit cannot change the letterhead', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property] = ownerStatementProperty($organization, $owner);

    $role = SubRole::create([
        'organization_id' => $organization->id,
        'name' => 'Collector',
        'slug' => 'collector-'.Str::random(4),
        'created_by' => $owner->id,
    ]);
    $role->subPermissions()->attach(
        SubPermission::where('key', SubPermissionKey::PaymentRecord->value)->pluck('id')
    );

    $staff = User::factory()->create(['onboarded_at' => now()]);
    $organization->users()->attach($staff->id, [
        'sub_role_id' => $role->id,
        'status' => 'active',
    ]);

    $this->actingAs($staff)
        ->put(ownerStatementUrl($organization, '/statements/branding'), [
            'target' => 'property',
            'property_id' => $property->id,
            'display_name' => 'Not allowed',
        ])
        ->assertRedirect();

    assertErrorToast();

    expect($property->fresh()->settings[StatementBrandingService::SETTINGS_KEY] ?? null)
        ->toBeNull();
});

test('staff without payment manage cannot open owner statements', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    ownerStatementProperty($organization, $owner);

    $staff = User::factory()->create(['onboarded_at' => now()]);
    $organization->users()->attach($staff->id, [
        'sub_role_id' => $organization->subRoles()->where('slug', 'caretaker')->firstOrFail()->id,
        'status' => 'active',
    ]);

    $this->actingAs($staff)
        ->get(ownerStatementUrl($organization, '/owner-statements'))
        ->assertRedirect();

    assertErrorToast();
});

test('a combined statement totals fees and distributions across properties', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$first, $firstLease] = ownerStatementProperty($organization, $owner, 'C-1');
    [$second, $secondLease] = ownerStatementProperty($organization, $owner, 'C-2');

    $first->forceFill([
        'settings' => [OwnerStatementTermsService::FEE_PERCENT_KEY => '10'],
    ])->save();
    $second->forceFill([
        'settings' => [OwnerStatementTermsService::FEE_PERCENT_KEY => '5'],
    ])->save();

    ownerStatementPayment($organization, $firstLease, '10000.00', 'rent', '2026-01-10');
    ownerStatementPayment($organization, $secondLease, '5000.00', 'rent', '2026-01-10');

    Expense::create([
        'organization_id' => $organization->id,
        'expenseable_type' => Property::class,
        'expenseable_id' => $first->id,
        'category' => 'maintenance',
        'amount' => '2000.00',
        'currency' => 'KES',
        'spent_on' => '2026-01-20',
        'status' => 'paid',
        'created_by' => $owner->id,
    ]);

    $combined = app(CombinedOwnerStatementService::class)
        ->forOrganization($organization, 2026, 1, [$first->id, $second->id]);

    expect($combined['sections'])->toHaveCount(1)
        ->and($combined['sections'][0]['collected'])->toBe('15000.00')
        ->and($combined['sections'][0]['expenses'])->toBe('2000.00')
        ->and($combined['sections'][0]['management_fee'])->toBe('1250.00')
        ->and($combined['sections'][0]['distribution'])->toBe('11750.00')
        ->and($combined['properties'])->toHaveCount(2);

    $single = app(OwnerStatementService::class)
        ->forProperty($organization, $first->fresh(), 2026, 1);

    expect($single['sections'][0]['management_fee'])->toBe('1000.00')
        ->and($single['sections'][0]['distribution'])->toBe('7000.00');

    $share = app(DocumentSharing::class)
        ->forOwnerStatementCombined($organization, 2026, 1, $owner);

    $this->get(route('shared.documents.show', $share->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('shared/owner-statement-combined')
            ->where('sections.0.distribution', '11750.00'));

    $this->get(route('shared.documents.pdf', $share->token))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('fee rules apply fixed, minimum, vat, reserve and opening balance', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property, $lease] = ownerStatementProperty($organization, $owner);

    $property->forceFill([
        'settings' => [
            OwnerStatementTermsService::FEE_PERCENT_KEY => '10',
            OwnerStatementTermsService::FEE_FIXED_KEY => '2000',
            OwnerStatementTermsService::FEE_VAT_KEY => '16',
            OwnerStatementTermsService::FEE_MINIMUM_KEY => '3000',
            OwnerStatementTermsService::RESERVE_KEY => '500',
            OwnerStatementTermsService::OPENING_BALANCE_KEY => '250',
        ],
    ])->save();

    ownerStatementPayment($organization, $lease, '15000.00', 'rent', '2026-01-10');

    $statement = app(OwnerStatementService::class)
        ->forProperty($organization, $property->fresh(), 2026, 1);

    expect($statement['sections'][0]['management_fee_base'])->toBe('3000.00')
        ->and($statement['sections'][0]['management_fee_vat'])->toBe('480.00')
        ->and($statement['sections'][0]['management_fee'])->toBe('3480.00')
        ->and($statement['sections'][0]['reserve'])->toBe('500.00')
        ->and($statement['sections'][0]['opening_balance'])->toBe('250.00')
        ->and($statement['sections'][0]['distribution'])->toBe('11270.00');

    $property->forceFill([
        'settings' => [
            ...$property->settings,
            OwnerStatementTermsService::FEE_FROM_KEY => '2027-01-01',
        ],
    ])->save();

    $future = app(OwnerStatementService::class)
        ->forProperty($organization, $property->fresh(), 2026, 1);

    expect($future['sections'][0]['management_fee'])->toBe('0.00')
        ->and($future['sections'][0]['distribution'])->toBe('14750.00');
});

test('the previous closed distribution becomes the next opening balance', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property, $lease] = ownerStatementProperty($organization, $owner);

    ownerStatementPayment($organization, $lease, '10000.00', 'rent', '2026-01-10');

    $january = app(OwnerStatementService::class)
        ->forProperty($organization, $property, 2026, 1);

    expect($january['sections'][0]['distribution'])->toBe('10000.00');

    app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 1);

    $february = app(OwnerStatementService::class)
        ->forProperty($organization, $property->fresh(), 2026, 2);

    expect($february['sections'][0]['opening_balance'])->toBe('10000.00');
});

test('a fee with an end date stops applying after that month', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property, $lease] = ownerStatementProperty($organization, $owner);

    $property->forceFill([
        'settings' => [
            OwnerStatementTermsService::FEE_PERCENT_KEY => '10',
            OwnerStatementTermsService::FEE_FROM_KEY => '2026-01-01',
            OwnerStatementTermsService::FEE_UNTIL_KEY => '2026-01-31',
        ],
    ])->save();

    ownerStatementPayment($organization, $lease, '10000.00', 'rent', '2026-01-10');
    ownerStatementPayment($organization, $lease, '10000.00', 'rent', '2026-02-10');

    $january = app(OwnerStatementService::class)
        ->forProperty($organization, $property->fresh(), 2026, 1);
    $february = app(OwnerStatementService::class)
        ->forProperty($organization, $property->fresh(), 2026, 2);

    expect($january['sections'][0]['management_fee'])->toBe('1000.00')
        ->and($february['sections'][0]['management_fee'])->toBe('0.00');
});

test('fee rules pick the range that covers the statement month', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property, $lease] = ownerStatementProperty($organization, $owner);

    $property->forceFill([
        'settings' => [
            OwnerStatementTermsService::RULES_KEY => [
                ['from' => '2026-01-01', 'until' => '2026-01-31', 'percent' => '10', 'fixed' => '0', 'vat_percent' => '0', 'minimum' => '0'],
                ['from' => '2026-02-01', 'until' => null, 'percent' => '5', 'fixed' => '0', 'vat_percent' => '0', 'minimum' => '0'],
            ],
        ],
    ])->save();

    ownerStatementPayment($organization, $lease, '10000.00', 'rent', '2026-01-10');
    ownerStatementPayment($organization, $lease, '10000.00', 'rent', '2026-02-10');

    $january = app(OwnerStatementService::class)
        ->forProperty($organization, $property->fresh(), 2026, 1);
    $february = app(OwnerStatementService::class)
        ->forProperty($organization, $property->fresh(), 2026, 2);

    expect($january['sections'][0]['management_fee'])->toBe('1000.00')
        ->and($february['sections'][0]['management_fee'])->toBe('500.00');
});

test('reserves fill to the target and release the excess', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property, $lease] = ownerStatementProperty($organization, $owner);

    $property->forceFill([
        'settings' => [
            OwnerStatementTermsService::RESERVE_KEY => '1000',
            OwnerStatementTermsService::RESERVE_TARGET_KEY => '1500',
        ],
    ])->save();

    ownerStatementPayment($organization, $lease, '10000.00', 'rent', '2026-01-10');

    $january = app(OwnerStatementService::class)
        ->forProperty($organization, $property->fresh(), 2026, 1);

    expect($january['sections'][0]['reserve'])->toBe('1000.00')
        ->and($january['sections'][0]['reserve_balance'])->toBe('1000.00')
        ->and($january['sections'][0]['distribution'])->toBe('9000.00');

    app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 1);

    OwnerPayout::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'year' => 2026,
        'month' => 1,
        'currency' => 'KES',
        'amount' => '9000.00',
        'method' => 'bank',
        'status' => OwnerPayout::STATUS_PAID,
        'paid_on' => '2026-02-02',
        'created_by' => $owner->id,
    ]);

    ownerStatementPayment($organization, $lease, '10000.00', 'rent', '2026-02-10');

    $february = app(OwnerStatementService::class)
        ->forProperty($organization, $property->fresh(), 2026, 2);

    expect($february['sections'][0]['reserve'])->toBe('500.00')
        ->and($february['sections'][0]['reserve_balance'])->toBe('1500.00');

    app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 2);

    OwnerPayout::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'year' => 2026,
        'month' => 2,
        'currency' => 'KES',
        'amount' => '9500.00',
        'method' => 'bank',
        'status' => OwnerPayout::STATUS_PAID,
        'paid_on' => '2026-03-02',
        'created_by' => $owner->id,
    ]);

    $property->forceFill([
        'settings' => [
            ...$property->settings,
            OwnerStatementTermsService::RESERVE_TARGET_KEY => '1000',
        ],
    ])->save();

    ownerStatementPayment($organization, $lease, '10000.00', 'rent', '2026-03-10');

    $march = app(OwnerStatementService::class)
        ->forProperty($organization, $property->fresh(), 2026, 3);

    expect($march['sections'][0]['reserve'])->toBe('0.00')
        ->and($march['sections'][0]['reserve_release'])->toBe('500.00')
        ->and($march['sections'][0]['reserve_balance'])->toBe('1000.00')
        ->and($march['sections'][0]['distribution'])->toBe('10500.00');
});

test('owner payouts can be recorded and corrected for a month', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property, $lease] = ownerStatementProperty($organization, $owner);

    ownerStatementPayment($organization, $lease, '10000.00', 'rent', '2026-01-10');

    $payload = [
        'property_id' => $property->id,
        'year' => 2026,
        'month' => 1,
        'currency' => 'KES',
        'amount' => '9000.00',
        'method' => 'bank',
        'reference' => 'PAY-100',
        'status' => 'paid',
        'paid_on' => '2026-02-02',
        'notes' => 'February payout.',
    ];

    $this->actingAs($owner)
        ->post(ownerStatementUrl($organization, '/owner-statements/payouts'), $payload)
        ->assertRedirect();

    $this->assertDatabaseHas('owner_payouts', [
        'property_id' => $property->id,
        'year' => 2026,
        'month' => 1,
        'currency' => 'KES',
        'amount' => '9000.00',
        'reference' => 'PAY-100',
    ]);

    $this->actingAs($owner)
        ->post(ownerStatementUrl($organization, '/owner-statements/payouts'), [
            ...$payload,
            'amount' => '500.00',
        ])
        ->assertRedirect();

    expect(OwnerPayout::query()->count())->toBe(2);

    $first = OwnerPayout::query()->orderBy('id')->firstOrFail();

    $this->actingAs($owner)
        ->put(ownerStatementUrl($organization, '/owner-statements/payouts/'.$first->id), [
            'amount' => '9500.00',
            'method' => 'bank',
            'reference' => 'PAY-100',
            'status' => 'pending',
            'paid_on' => '2026-02-02',
            'notes' => 'Corrected.',
        ])
        ->assertRedirect();

    $this->actingAs($owner)
        ->get(ownerStatementUrl($organization, '/owner-statements?year=2026&month=1'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('payouts.0.amount', '9500.00')
            ->where('payouts.0.status', 'pending')
            ->where('payouts.1.amount', '500.00'));

    $second = OwnerPayout::query()->orderByDesc('id')->firstOrFail();

    $this->actingAs($owner)
        ->delete(ownerStatementUrl($organization, '/owner-statements/payouts/'.$second->id))
        ->assertRedirect();

    expect(OwnerPayout::query()->count())->toBe(1);
});

test('fees and reserves can be set per currency', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property] = ownerStatementProperty($organization, $owner);

    $property->forceFill([
        'settings' => [
            OwnerStatementTermsService::RULES_KEY => [
                ['from' => '2026-01-01', 'until' => null, 'currency' => 'KES', 'percent' => '10', 'fixed' => '0', 'vat_percent' => '0', 'minimum' => '0'],
                ['from' => '2026-01-01', 'until' => null, 'currency' => 'USD', 'percent' => '5', 'fixed' => '0', 'vat_percent' => '0', 'minimum' => '0'],
            ],
            OwnerStatementTermsService::RESERVE_TERMS_KEY => [
                'KES' => ['reserve' => '100', 'target' => '500', 'release' => '0'],
                'USD' => ['reserve' => '20', 'target' => '100', 'release' => '0'],
            ],
        ],
    ])->save();

    $terms = app(OwnerStatementTermsService::class);

    expect($terms->fees($property->fresh(), '1000.00', 2026, 1, 'KES')['total'])->toBe('100.00')
        ->and($terms->fees($property->fresh(), '1000.00', 2026, 1, 'USD')['total'])->toBe('50.00')
        ->and($terms->reserveFor($property->fresh(), 2026, 1, 'KES')['hold'])->toBe('100.00')
        ->and($terms->reserveFor($property->fresh(), 2026, 1, 'USD')['hold'])->toBe('20.00');
});

test('overlapping fee rules are rejected and saved rules are audited', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property] = ownerStatementProperty($organization, $owner);

    $payload = [
        'property_id' => $property->id,
        'rules' => [
            ['from' => '2026-01-01', 'until' => null, 'currency' => 'KES', 'percent' => '10', 'fixed' => '0', 'vat_percent' => '0', 'minimum' => '0'],
            ['from' => '2026-02-01', 'until' => null, 'currency' => 'KES', 'percent' => '5', 'fixed' => '0', 'vat_percent' => '0', 'minimum' => '0'],
        ],
    ];

    $this->actingAs($owner)
        ->put(ownerStatementUrl($organization, '/owner-statements/fee-rules'), $payload)
        ->assertSessionHasErrors('rules.1.from');

    $payload['rules'][0]['until'] = '2026-01-31';

    $this->actingAs($owner)
        ->put(ownerStatementUrl($organization, '/owner-statements/fee-rules'), $payload)
        ->assertRedirect();

    $this->assertDatabaseHas('activity_log', [
        'description' => 'Updated owner fee rules for '.$property->name,
    ]);
});

test('payout reconciliation shows variance and exports csv', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property, $lease] = ownerStatementProperty($organization, $owner);

    ownerStatementPayment($organization, $lease, '10000.00', 'rent', '2026-01-10');

    foreach ([['4000.00', OwnerPayout::STATUS_PAID], ['1000.00', OwnerPayout::STATUS_PENDING]] as [$amount, $status]) {
        OwnerPayout::create([
            'organization_id' => $organization->id,
            'property_id' => $property->id,
            'year' => 2026,
            'month' => 1,
            'currency' => 'KES',
            'amount' => $amount,
            'method' => 'bank',
            'status' => $status,
            'paid_on' => '2026-02-02',
            'created_by' => $owner->id,
        ]);
    }

    $this->actingAs($owner)
        ->get(ownerStatementUrl($organization, '/owner-statements/payouts/reconciliation?year=2026&month=1'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/owner-payout-reconciliation')
            ->where('rows.0.distribution', '10000.00')
            ->where('rows.0.paid', '4000.00')
            ->where('rows.0.pending', '1000.00')
            ->where('rows.0.variance', '6000.00')
            ->where('rows.0.status', 'unpaid')
            ->where('rows.0.payout_rows', fn ($rows) => count($rows) === 2)
            ->where('rows.0.bucket', '90+')
            ->where('ageing.0.bucket', '90+')
            ->where('ageing.0.variance', '6000.00'));

    $csv = $this->actingAs($owner)
        ->get(ownerStatementUrl($organization, '/owner-statements/payouts/reconciliation.csv?year=2026&month=1'))
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain('Property,Currency,Distribution,Paid,Pending,Variance,Payouts,Status');

    $this->actingAs($owner)
        ->get(ownerStatementUrl($organization, '/owner-statements/payouts/reconciliation?year=2026&month=1&currency=USD'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('rows', 0));

    $this->actingAs($owner)
        ->get(ownerStatementUrl($organization, '/owner-statements/payouts/reconciliation.pdf?year=2026&month=1'))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('an all-currency fee rule cannot overlap a specific-currency rule', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property] = ownerStatementProperty($organization, $owner);

    $this->actingAs($owner)
        ->put(ownerStatementUrl($organization, '/owner-statements/fee-rules'), [
            'property_id' => $property->id,
            'rules' => [
                ['from' => '2026-01-01', 'until' => null, 'currency' => null, 'percent' => '10', 'fixed' => '0', 'vat_percent' => '0', 'minimum' => '0'],
                ['from' => '2026-02-01', 'until' => null, 'currency' => 'KES', 'percent' => '5', 'fixed' => '0', 'vat_percent' => '0', 'minimum' => '0'],
            ],
        ])
        ->assertSessionHasErrors('rules.1.from');
});

test('payout history filters and imports csv rows', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property, $lease] = ownerStatementProperty($organization, $owner);

    OwnerPayout::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'year' => 2026,
        'month' => 1,
        'currency' => 'KES',
        'amount' => '5000.00',
        'method' => 'bank',
        'reference' => 'PAY-500',
        'status' => OwnerPayout::STATUS_PAID,
        'paid_on' => '2026-02-02',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->get(ownerStatementUrl($organization, '/owner-statements/payouts/history?year=2026&currency=KES'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/owner-payout-history')
            ->has('payouts', 1)
            ->where('payouts.0.reference', 'PAY-500'));

    $csv = "property_slug,year,month,currency,amount,method,reference,status,paid_on,notes\n"
        .$property->slug.",2026,2,KES,2500.00,bank,PAY-250,paid,2026-03-02,Imported\n"
        ."missing,2026,2,KES,999.00,bank,BAD,paid,2026-03-02,Bad row\n";

    $this->actingAs($owner)
        ->post(ownerStatementUrl($organization, '/owner-statements/payouts/import'), [
            'file' => UploadedFile::fake()->createWithContent('payouts.csv', $csv),
        ])
        ->assertRedirect();

    expect(OwnerPayout::query()->count())->toBe(2)
        ->and(OwnerPayout::query()->where('reference', 'PAY-250')->exists())->toBeTrue();

    // Re-importing the same reference/amount must be flagged as a duplicate.
    $this->actingAs($owner)
        ->post(ownerStatementUrl($organization, '/owner-statements/payouts/import'), [
            'file' => UploadedFile::fake()->createWithContent('payouts.csv', $csv),
        ])
        ->assertRedirect();

    expect(OwnerPayout::query()->count())->toBe(2);

    $import = OwnerPayoutImport::query()->latest('id')->firstOrFail();

    expect($import->duplicates)->toBe(1)
        ->and($import->skipped)->toBe(1)
        ->and($import->errors)->toHaveCount(2);

    $errors = $this->actingAs($owner)
        ->get(ownerStatementUrl($organization, '/owner-statements/payouts/imports/'.$import->id.'/errors'))
        ->assertOk()
        ->streamedContent();

    expect($errors)->toContain('Duplicate payout skipped.');

    $this->actingAs($owner)
        ->get(ownerStatementUrl($organization, '/owner-statements/payouts/imports'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/owner-payout-imports')
            ->has('imports', 2));
});

test('payout history paginates', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property] = ownerStatementProperty($organization, $owner);

    for ($index = 1; $index <= 30; $index++) {
        OwnerPayout::create([
            'organization_id' => $organization->id,
            'property_id' => $property->id,
            'year' => 2026,
            'month' => 1,
            'currency' => 'KES',
            'amount' => '100.00',
            'method' => 'bank',
            'reference' => 'PAY-'.$index,
            'status' => OwnerPayout::STATUS_PAID,
            'paid_on' => '2026-02-02',
            'created_by' => $owner->id,
        ]);
    }

    $this->actingAs($owner)
        ->get(ownerStatementUrl($organization, '/owner-statements/payouts/history?year=2026'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('payouts', 25)
            ->where('pagination.current_page', 1)
            ->where('pagination.last_page', 2)
            ->where('pagination.total', 30));

    $this->actingAs($owner)
        ->get(ownerStatementUrl($organization, '/owner-statements/payouts/history?year=2026&page=2'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('payouts', 5));
});

test('bank statement lines auto-match a paid payout', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property] = ownerStatementProperty($organization, $owner);

    $payout = OwnerPayout::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'year' => 2026,
        'month' => 1,
        'currency' => 'KES',
        'amount' => '5000.00',
        'method' => 'bank',
        'reference' => 'PAY-BANK',
        'status' => OwnerPayout::STATUS_PAID,
        'paid_on' => '2026-02-02',
        'created_by' => $owner->id,
    ]);

    $near = OwnerPayout::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'year' => 2026,
        'month' => 1,
        'currency' => 'KES',
        'amount' => '3000.00',
        'method' => 'bank',
        'reference' => 'NEAR',
        'status' => OwnerPayout::STATUS_PAID,
        'paid_on' => '2026-02-02',
        'created_by' => $owner->id,
    ]);

    $csv = "date,description,reference,amount,currency,source\n"
        ."2026-02-03,Owner payout,PAY-BANK,5000.00,KES,bank\n"
        ."2026-02-03,Owner payout duplicate,PAY-BANK,5000.00,KES,bank\n"
        ."2026-02-03,Near amount,NEAR,3020.00,KES,bank\n"
        ."2026-02-04,Unknown line,OTHER,999.00,KES,bank\n";

    $this->actingAs($owner)
        ->post(ownerStatementUrl($organization, '/owner-statements/payouts/bank-lines/import'), [
            'file' => UploadedFile::fake()->createWithContent('bank.csv', $csv),
        ])
        ->assertRedirect();

    $line = BankStatementLine::query()->where('reference', 'PAY-BANK')->firstOrFail();

    expect($line->status)->toBe(BankStatementLine::STATUS_MATCHED)
        ->and($line->matched_payout_id)->toBe($payout->id)
        ->and($line->match_score)->toBeGreaterThanOrEqual(9)
        ->and(BankStatementLine::query()->where('reference', 'OTHER')->firstOrFail()->status)
        ->toBe(BankStatementLine::STATUS_UNMATCHED);
});

test('reconciliation ages unpaid variance from the lease due date', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = ownerStatementOrganization($owner);
    [$property, $lease] = ownerStatementProperty($organization, $owner);

    ownerStatementPayment($organization, $lease, '1000.00', 'rent', '2026-01-10');

    $this->actingAs($owner)
        ->get(ownerStatementUrl($organization, '/owner-statements/payouts/reconciliation?year=2026&month=1'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.due_date', '2026-01-01')
            ->where('rows.0.bucket', '90+'));
});
