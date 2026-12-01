<?php

use App\Enums\SubPermissionKey;
use App\Mail\BoardPackMail;
use App\Models\Branch;
use App\Models\Delegation;
use App\Models\Expense;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\SubPermission;
use App\Models\SubRole;
use App\Models\User;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function datasetOrg(User $owner): Organization
{
    return app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Dataset Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
}

function datasetProperty(Organization $organization, User $owner, string $name, string $slug): Property
{
    return $organization->properties()->create([
        'name' => $name,
        'slug' => $slug,
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
}

function datasetUrl(Organization $organization, string $path): string
{
    $domain = $organization->tenant->domains()->firstOrCreate([
        'domain' => $organization->slug.'.datasets.test',
    ]);

    return "http://{$domain->domain}{$path}";
}

/**
 * Display money cells carry thousands separators; strip them before the
 * float comparison so 15,000.00 reads as 15000.00.
 */
function datasetFloat(string $value): float
{
    return (float) str_replace(',', '', $value);
}

function datasetLease(Organization $organization, Property $property, $unit, Person $person, string $rent, string $currency, string $startsAt): Lease
{
    return Lease::create([
        'person_id' => $person->id,
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'starts_at' => $startsAt,
        'rent_amount' => $rent,
        'rent_frequency' => 'monthly',
        'currency' => $currency,
        'status' => 'active',
    ]);
}

function datasetPayment(Organization $organization, Lease $lease, string $amount, string $currency, string $paidOn, string $type = 'rent'): Payment
{
    return Payment::create([
        'organization_id' => $organization->id,
        'lease_id' => $lease->id,
        'amount' => $amount,
        'currency' => $currency,
        'paid_on' => $paidOn,
        'period_start' => $paidOn,
        'period_end' => $paidOn,
        'method' => 'mpesa',
        'status' => 'received',
        'type' => $type,
        'created_by' => $organization->users()->wherePivot('is_owner', true)->first()->id,
    ]);
}

function datasetManagedStaff(Organization $organization, User $owner, Property $property): User
{
    $role = SubRole::create([
        'organization_id' => $organization->id,
        'name' => 'Dataset Manager',
        'slug' => 'dataset-manager-'.$organization->id,
        'created_by' => $owner->id,
    ]);
    $role->subPermissions()->attach(SubPermission::whereIn('key', [SubPermissionKey::LeaseManage->value, SubPermissionKey::LeaseManageTemplates->value])->pluck('id'));

    $staff = User::factory()->create(['onboarded_at' => now()]);
    $organization->users()->attach($staff->id, ['sub_role_id' => $role->id, 'status' => 'active']);

    $membership = OrganizationUser::where('organization_id', $organization->id)->where('user_id', $staff->id)->firstOrFail();

    Delegation::create([
        'organization_id' => $organization->id,
        'organization_user_id' => $membership->id,
        'delegatable_type' => Property::class,
        'delegatable_id' => $property->id,
        'created_by' => $owner->id,
    ]);

    return $staff;
}

test('rent collection buckets expected versus collected per currency', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = datasetOrg($owner);
    $kesProperty = datasetProperty($organization, $owner, 'KES Block', 'kes-block');
    $usdProperty = datasetProperty($organization, $owner, 'USD Block', 'usd-block');

    $kesUnit = $kesProperty->units()->create(['name' => 'K1', 'status' => 'occupied', 'created_by' => $owner->id]);
    $usdUnit = $usdProperty->units()->create(['name' => 'U1', 'status' => 'occupied', 'created_by' => $owner->id]);

    $kesLease = datasetLease($organization, $kesProperty, $kesUnit, Person::create(['first_name' => 'A', 'last_name' => 'Tenant']), '10000.00', 'KES', '2026-01-01');
    $usdLease = datasetLease($organization, $usdProperty, $usdUnit, Person::create(['first_name' => 'B', 'last_name' => 'Tenant']), '100.00', 'USD', '2026-01-01');

    datasetPayment($organization, $kesLease, '10000.00', 'KES', '2026-01-05');
    datasetPayment($organization, $usdLease, '50.00', 'USD', '2026-01-05');

    $response = $this->actingAs($owner)
        ->get(datasetUrl($organization, '/reports/data?type=rent_collection&from=2026-01-01&to=2026-01-31'))
        ->assertOk()
        ->assertJsonPath('rows.0.currency', 'KES')
        ->assertJsonPath('rows.0.match_rate', '100%')
        ->assertJsonPath('rows.1.currency', 'USD')
        ->assertJsonPath('rows.1.match_rate', '50%');

    $summary = $response->json('summary');

    expect(datasetFloat($summary['Expected (KES)']))->toBe(10000.00)
        ->and(datasetFloat($summary['Collected (KES)']))->toBe(10000.00)
        ->and(datasetFloat($summary['Expected (USD)']))->toBe(100.00)
        ->and(datasetFloat($summary['Collected (USD)']))->toBe(50.00);
});

test('arrears ageing buckets per currency and narrows by branch', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = datasetOrg($owner);
    $kesProperty = datasetProperty($organization, $owner, 'KES Block', 'kes-block');
    $usdProperty = datasetProperty($organization, $owner, 'USD Block', 'usd-block');
    $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'West', 'slug' => 'west']);
    $usdProperty->update(['branch_id' => $branch->id]);

    $kesUnit = $kesProperty->units()->create(['name' => 'K1', 'status' => 'occupied', 'created_by' => $owner->id]);
    $usdUnit = $usdProperty->units()->create(['name' => 'U1', 'status' => 'occupied', 'created_by' => $owner->id]);

    // Ancient unpaid KES lease: deep in the 90+ bucket.
    datasetLease($organization, $kesProperty, $kesUnit, Person::create(['first_name' => 'A', 'last_name' => 'Tenant']), '10000.00', 'KES', '2025-01-01');

    // USD lease paid in full: sits in current.
    $usdLease = datasetLease($organization, $usdProperty, $usdUnit, Person::create(['first_name' => 'B', 'last_name' => 'Tenant']), '100.00', 'USD', '2026-01-01');
    $months = Lease::whereKey($usdLease->id)->first()->starts_at->diffInMonths(now()) + 1;
    datasetPayment($organization, $usdLease, number_format($months * 100, 2, '.', ''), 'USD', now()->toDateString());

    $response = $this->actingAs($owner)
        ->get(datasetUrl($organization, '/reports/data?type=arrears_ageing'))
        ->assertOk()
        ->assertJsonPath('rows.0.bucket', 'Current')
        ->assertJsonPath('rows.0.currency', 'USD');

    $summary = $response->json('summary');

    expect(datasetFloat($summary['Total arrears (KES)']))->toBeGreaterThan(0.00)
        ->and(datasetFloat($summary['Total arrears (USD)']))->toBe(0.00);

    // Branch narrows to the USD property only: no KES rows survive.
    $branchResponse = $this->actingAs($owner)
        ->get(datasetUrl($organization, "/reports/data?type=arrears_ageing&branch={$branch->id}"))
        ->assertOk();

    expect(collect($branchResponse->json('rows'))->pluck('currency')->unique()->all())->toBe(['USD']);
});

test('property pl nets takings minus expenses per property per currency', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = datasetOrg($owner);
    $kesProperty = datasetProperty($organization, $owner, 'KES Block', 'kes-block');
    $usdProperty = datasetProperty($organization, $owner, 'USD Block', 'usd-block');

    $kesUnit = $kesProperty->units()->create(['name' => 'K1', 'status' => 'occupied', 'created_by' => $owner->id]);
    $usdUnit = $usdProperty->units()->create(['name' => 'U1', 'status' => 'occupied', 'created_by' => $owner->id]);

    $kesLease = datasetLease($organization, $kesProperty, $kesUnit, Person::create(['first_name' => 'A', 'last_name' => 'Tenant']), '20000.00', 'KES', '2026-01-01');
    $usdLease = datasetLease($organization, $usdProperty, $usdUnit, Person::create(['first_name' => 'B', 'last_name' => 'Tenant']), '500.00', 'USD', '2026-01-01');

    datasetPayment($organization, $kesLease, '20000.00', 'KES', '2026-03-05');
    datasetPayment($organization, $usdLease, '500.00', 'USD', '2026-03-05');

    Expense::create([
        'organization_id' => $organization->id,
        'expenseable_type' => Property::class,
        'expenseable_id' => $kesProperty->id,
        'category' => 'maintenance',
        'amount' => '5000.00',
        'currency' => 'KES',
        'spent_on' => '2026-03-10',
        'created_by' => $owner->id,
    ]);

    $response = $this->actingAs($owner)
        ->get(datasetUrl($organization, '/reports/data?type=property_pl&from=2026-01-01&to=2026-12-31'))
        ->assertOk()
        ->assertJsonPath('rows.0.property', 'KES Block')
        ->assertJsonPath('rows.0.net', '15,000.00 KES')
        ->assertJsonPath('rows.1.property', 'USD Block')
        ->assertJsonPath('rows.1.net', '500.00 USD');

    $summary = $response->json('summary');

    expect(datasetFloat($summary['Net (KES)']))->toBe(15000.00)
        ->and(datasetFloat($summary['Net (USD)']))->toBe(500.00);
});

test('branch filter narrows the expenses dataset', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = datasetOrg($owner);
    $eastProperty = datasetProperty($organization, $owner, 'East Block', 'east-block');
    $westProperty = datasetProperty($organization, $owner, 'West Block', 'west-block');
    $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'West', 'slug' => 'west']);
    $westProperty->update(['branch_id' => $branch->id]);

    foreach ([$eastProperty, $westProperty] as $property) {
        Expense::create([
            'organization_id' => $organization->id,
            'expenseable_type' => Property::class,
            'expenseable_id' => $property->id,
            'category' => 'cleaning',
            'amount' => '700.00',
            'currency' => 'KES',
            'spent_on' => '2026-04-01',
            'created_by' => $owner->id,
        ]);
    }

    $response = $this->actingAs($owner)
        ->get(datasetUrl($organization, "/reports/data?type=expenses&branch={$branch->id}"))
        ->assertOk()
        ->assertJsonPath('summary.Entries', 1);

    expect(datasetFloat($response->json('summary')['Total expenses (KES)']))->toBe(700.00);
});

test('delegated staff only see their own properties in reports', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = datasetOrg($owner);
    $ownProperty = datasetProperty($organization, $owner, 'Own Block', 'own-block');
    $otherProperty = datasetProperty($organization, $owner, 'Other Block', 'other-block');

    $ownUnit = $ownProperty->units()->create(['name' => 'O1', 'status' => 'occupied', 'created_by' => $owner->id]);
    $otherUnit = $otherProperty->units()->create(['name' => 'X1', 'status' => 'occupied', 'created_by' => $owner->id]);

    $ownLease = datasetLease($organization, $ownProperty, $ownUnit, Person::create(['first_name' => 'A', 'last_name' => 'Tenant']), '10000.00', 'KES', '2026-01-01');
    $otherLease = datasetLease($organization, $otherProperty, $otherUnit, Person::create(['first_name' => 'B', 'last_name' => 'Tenant']), '9000.00', 'KES', '2026-01-01');

    datasetPayment($organization, $ownLease, '10000.00', 'KES', '2026-01-05');
    datasetPayment($organization, $otherLease, '9000.00', 'KES', '2026-01-05');

    $staff = datasetManagedStaff($organization, $owner, $ownProperty);

    $response = $this->actingAs($staff)
        ->get(datasetUrl($organization, '/reports/data?type=rent_collection&from=2026-01-01&to=2026-01-31'))
        ->assertOk()
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.property', 'Own Block');

    expect(datasetFloat($response->json('summary')['Collected (KES)']))->toBe(10000.00);
});

test('board pack sends weekly packs when due and stamps the send', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = datasetOrg($owner);
    $property = datasetProperty($organization, $owner, 'KES Block', 'kes-block');
    $unit = $property->units()->create(['name' => 'K1', 'status' => 'occupied', 'created_by' => $owner->id]);
    $lease = datasetLease($organization, $property, $unit, Person::create(['first_name' => 'A', 'last_name' => 'Tenant']), '10000.00', 'KES', '2026-01-01');
    datasetPayment($organization, $lease, '10000.00', 'KES', now()->toDateString());

    $organization->settings = ['board_pack_frequency' => 'weekly'];
    $organization->save();

    $this->artisan('board-pack:send')->assertSuccessful();

    Mail::assertSent(BoardPackMail::class, fn ($mail) => $mail->hasTo($owner->email));
    expect($organization->fresh()->settings['board_pack_last_sent'])->toBe(now()->toDateString());

    // A second run the same morning stays quiet.
    Mail::fake();
    $this->artisan('board-pack:send')->assertSuccessful();
    Mail::assertNothingSent();
});

test('report settings update the board pack cadence', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = datasetOrg($owner);
    datasetProperty($organization, $owner, 'KES Block', 'kes-block');

    $this->actingAs($owner)
        ->from(datasetUrl($organization, '/reports'))
        ->put(datasetUrl($organization, '/reports/settings'), ['board_pack_frequency' => 'monthly'])
        ->assertRedirect();

    expect($organization->fresh()->settings['board_pack_frequency'])->toBe('monthly');
});

test('overview answers who has not paid, what is empty, and what broke', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = datasetOrg($owner);
    $property = datasetProperty($organization, $owner, 'KES Block', 'kes-block');

    $occupiedUnit = $property->units()->create(['name' => 'K1', 'status' => 'occupied', 'created_by' => $owner->id]);
    $property->units()->create(['name' => 'K2', 'status' => 'vacant', 'created_by' => $owner->id]);

    datasetLease($organization, $property, $occupiedUnit, Person::create(['first_name' => 'A', 'last_name' => 'Tenant']), '10000.00', 'KES', '2025-06-01');

    MaintenanceRequest::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'raised_by' => $owner->id,
        'title' => 'Burst pipe',
        'description' => 'Water everywhere.',
        'status' => 'opened',
        'priority' => 'urgent',
    ]);

    $this->actingAs($owner)
        ->get(datasetUrl($organization, '/overview'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('answers.arrears.0.occupant', 'A Tenant')
            ->where('answers.vacant_units.0.unit', 'K2')
            ->where('answers.open_issues.0.title', 'Burst pipe'));
});
