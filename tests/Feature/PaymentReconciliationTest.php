<?php

use App\Actions\Deposits\MarkDepositRefundPaid;
use App\Data\Deposits\MarkDepositRefundPaidData;
use App\Enums\DepositRefundStatus;
use App\Enums\SubPermissionKey;
use App\Models\Delegation;
use App\Models\DepositRefund;
use App\Models\FxRate;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\SubPermission;
use App\Models\SubRole;
use App\Models\User;
use App\Services\RentArrearsService;
use App\Services\TenantService;
use App\Support\Fx;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function reconOrg(User $owner): Organization
{
    return app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Recon Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
}

function reconUrl(Organization $organization, string $path = ''): string
{
    $domain = $organization->tenant->domains()->value('domain');

    return "http://{$domain}{$path}";
}

function reconProperty(Organization $org, User $owner, string $name): Property
{
    $property = $org->properties()->create([
        'name' => $name,
        'slug' => Str::slug($name).'-'.Str::random(4),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
    $property->units()->create(['name' => 'U1', 'status' => 'occupied', 'created_by' => $owner->id]);

    return $property->refresh();
}

function reconLease(Organization $org, Property $property, string $phone, string $rent = '15000.00'): Lease
{
    $person = Person::create(['first_name' => 'Tenant', 'last_name' => Str::random(5), 'phone' => $phone]);

    return Lease::create([
        'person_id' => $person->id,
        'organization_id' => $org->id,
        'property_id' => $property->id,
        'unit_id' => $property->units()->first()->id,
        'starts_at' => '2026-01-01',
        'rent_amount' => $rent,
        'rent_frequency' => 'monthly',
        'currency' => 'KES',
        'status' => 'active',
    ]);
}

function recordOnlyStaff(Organization $org, User $owner, Property $delegated): User
{
    $role = SubRole::create([
        'organization_id' => $org->id,
        'name' => 'Collector',
        'slug' => 'collector',
        'created_by' => $owner->id,
    ]);
    $role->subPermissions()->attach(
        SubPermission::where('key', SubPermissionKey::PaymentRecord->value)->pluck('id')
    );

    $staff = User::factory()->create(['onboarded_at' => now()]);
    $org->users()->attach($staff->id, ['sub_role_id' => $role->id, 'status' => 'active']);

    $membership = OrganizationUser::where('organization_id', $org->id)->where('user_id', $staff->id)->firstOrFail();
    Delegation::create([
        'organization_id' => $org->id,
        'organization_user_id' => $membership->id,
        'delegatable_type' => Property::class,
        'delegatable_id' => $delegated->id,
        'created_by' => $owner->id,
    ]);

    return $staff;
}

function c2bPost(array $overrides = []): array
{
    return [
        'TransID' => 'TX'.Str::upper(Str::random(8)),
        'TransAmount' => 15000.00,
        'MSISDN' => '254712345678',
        'BillRefNumber' => 'RENT-JAN',
        'FirstName' => 'Tenant',
        'TransTime' => '20261130100000',
        ...$overrides,
    ];
}

test('resolve finds the active lease by name, phone, unit, and past reference', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = reconOrg($owner);
    $property = reconProperty($org, $owner, 'Sunset');
    $lease = reconLease($org, $property, '+254712345678');

    $this->actingAs($owner)->getJson(reconUrl($org, '/payments/resolve?search=Tenant'))->assertOk()
        ->assertJsonFragment(['id' => $lease->id]);

    $this->actingAs($owner)->getJson(reconUrl($org, '/payments/resolve?search=0712'))->assertOk()
        ->assertJsonFragment(['id' => $lease->id]);

    $this->actingAs($owner)->getJson(reconUrl($org, '/payments/resolve?search=U1'))->assertOk()
        ->assertJsonFragment(['id' => $lease->id]);
});

test('resolve hides leases outside a record-only collectors delegation', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = reconOrg($owner);
    $home = reconProperty($org, $owner, 'Home Block');
    $away = reconProperty($org, $owner, 'Away Block');
    $homeLease = reconLease($org, $home, '+254711111111');
    reconLease($org, $away, '+254722222222');
    $staff = recordOnlyStaff($org, $owner, $home);

    $response = $this->actingAs($staff)->getJson(reconUrl($org, '/payments/resolve?search=Tenant'));
    $response->assertOk();
    $ids = collect($response->json())->pluck('id')->all();

    expect($ids)->toContain($homeLease->id)->and(count($ids))->toBe(1);
});

test('record-only collector records and loops back to the form', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = reconOrg($owner);
    $property = reconProperty($org, $owner, 'Sunset');
    $lease = reconLease($org, $property, '+254711111111');
    $staff = recordOnlyStaff($org, $owner, $property);

    $this->actingAs($staff)->get(reconUrl($org, '/payments/create'))->assertOk();

    $this->actingAs($staff)
        ->post(reconUrl($org, '/payments'), [
            'lease_id' => $lease->id,
            'amount' => '15000.00',
            'currency' => 'KES',
            'paid_on' => '2026-11-30',
            'method' => 'cash',
            'status' => 'received',
        ])
        ->assertRedirect(reconUrl($org, '/payments/create'));

    expect(Payment::where('organization_id', $org->id)->count())->toBe(1);
});

test('record-only collector cannot touch the index or outside leases', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = reconOrg($owner);
    $home = reconProperty($org, $owner, 'Home Block');
    $away = reconProperty($org, $owner, 'Away Block');
    reconLease($org, $home, '+254711111111');
    $awayLease = reconLease($org, $away, '+254722222222');
    $staff = recordOnlyStaff($org, $owner, $home);

    $this->actingAs($staff)->get(reconUrl($org, '/payments'))->assertRedirect();
    assertErrorToast();

    $this->actingAs($staff)
        ->from(reconUrl($org, '/payments/create'))
        ->post(reconUrl($org, '/payments'), [
            'lease_id' => $awayLease->id,
            'amount' => '15000.00',
            'currency' => 'KES',
            'paid_on' => '2026-11-30',
            'method' => 'cash',
            'status' => 'received',
        ])
        ->assertRedirect();
    assertErrorToast();

    expect(Payment::where('organization_id', $org->id)->count())->toBe(0);
});

test('c2b confirmation ingests once and the summary shows it', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = reconOrg($owner);
    $property = reconProperty($org, $owner, 'Sunset');
    reconLease($org, $property, '+254712345678');

    $url = reconUrl($org, '/payments/c2b/confirm');

    $this->postJson($url, c2bPost(['TransID' => 'TXSUMMARY1']))->assertOk()->assertJson(['ok' => true]);
    $this->postJson($url, c2bPost(['TransID' => 'TXSUMMARY1']))->assertOk()->assertJson(['ok' => true]);

    expect(Payment::where('organization_id', $org->id)->where('mpesa_receipt', 'TXSUMMARY1')->count())->toBe(1);

    // The sender phone and rent match the lease, so it auto-matched.
    $this->actingAs($owner)->get(reconUrl($org, '/payments'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary.c2b.total', 1)
            ->where('summary.c2b.matched', 1)
            ->where('summary.c2b.rate', fn ($rate) => (float) $rate === 100.0)
            ->where('summary.suspense.count', 0)
            ->has('summary.received', 1));
});

test('marking a refund paid writes the linked payout without touching arrears', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = reconOrg($owner);
    $property = reconProperty($org, $owner, 'Sunset');
    $lease = reconLease($org, $property, '+254711111111', '20000.00');

    $refund = DepositRefund::create([
        'organization_id' => $org->id,
        'lease_id' => $lease->id,
        'amount_cents' => 2500000,
        'currency' => 'KES',
        'reason' => 'End of lease',
        'status' => DepositRefundStatus::Approved,
        'requested_by' => $owner->id,
        'decided_by' => $owner->id,
        'decided_at' => now(),
    ]);

    $receivedBefore = (float) Payment::where('organization_id', $org->id)->where('status', 'received')->sum('amount');

    app(MarkDepositRefundPaid::class)->handle(
        $refund,
        $owner,
        new MarkDepositRefundPaidData(reference: 'TXB2C001'),
    );

    $payout = Payment::where('organization_id', $org->id)->where('deposit_refund_id', $refund->id)->firstOrFail();

    expect($payout->status)->toBe('refunded')
        ->and($payout->type)->toBe('other')
        ->and((float) $payout->amount)->toBe(25000.00)
        ->and($payout->lease_id)->toBe($lease->id);

    $receivedAfter = (float) Payment::where('organization_id', $org->id)->where('status', 'received')->sum('amount');
    expect($receivedAfter)->toBe($receivedBefore);
});

test('ageing buckets leases and fx converts foreign currency', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = reconOrg($owner);
    $property = reconProperty($org, $owner, 'Sunset');
    reconLease($org, $property, '+254711111111', '10000.00');

    $ageing = app(RentArrearsService::class)->ageingFor($org);

    // PHP casts numeric-string array keys to int.
    expect(array_keys($ageing))->toBe(['current', 30, 60, '90+'])
        ->and($ageing['current']['leases'] + $ageing['30']['leases'] + $ageing['60']['leases'] + $ageing['90+']['leases'])->toBe(1);

    expect(Fx::toKes('100.00', 'KES'))->toBe('100.00');
    expect(Fx::toKes('100.00', 'USD'))->toBe('100.00');

    FxRate::create(['currency' => 'USD', 'rate_to_kes' => '129.50']);
    expect(Fx::toKes('100.00', 'USD'))->toBe('12950.00');
});
