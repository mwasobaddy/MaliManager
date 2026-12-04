<?php

use App\Actions\PaymentPlans\CreatePaymentPlan;
use App\Actions\Payments\CreatePayment;
use App\Actions\Payments\DeletePayment;
use App\Models\Lease;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\OrganizationMpesaSetting;
use App\Models\PaymentPlan;
use App\Models\PaymentPlanInstallment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\RentPaymentIntent;
use App\Models\User;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function planOrganization(User $owner): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Plan Rentals',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => 'simple',
        'currency' => 'KES',
    ]);
    $organization->save();

    return $organization;
}

function planUrl(Organization $organization, string $path): string
{
    return 'http://'.$organization->tenant->domains()->value('domain').$path;
}

function planTenancy(Organization $organization, User $owner): array
{
    $property = $organization->properties()->create([
        'name' => 'Plan House',
        'slug' => Str::slug('Plan House').'-'.$organization->id,
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    $unit = $property->units()->create([
        'name' => 'PL-1',
        'status' => 'occupied',
        'rent_amount' => 10000,
        'rent_frequency' => 'monthly',
        'created_by' => $owner->id,
    ]);

    $person = Person::create([
        'first_name' => 'Plan',
        'last_name' => 'Tenant',
        'phone' => '+254722777888',
        'status' => 'active',
    ]);

    $tenant = User::factory()->create([
        'person_id' => $person->id,
        'phone' => '+254722777888',
        'onboarded_at' => now(),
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
        'currency' => 'KES',
        'starts_at' => now()->subMonth()->toDateString(),
        'status' => 'active',
    ]);

    return [$property, $unit, $lease, $tenant];
}

test('an owner can split the outstanding balance into instalments', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = planOrganization($owner);
    [, , $lease] = planTenancy($organization, $owner);

    $this->actingAs($owner)
        ->post(planUrl($organization, '/payment-plans'), [
            'lease_id' => $lease->id,
            'installments' => 3,
            'starts_on' => now()->toDateString(),
            'note' => 'Agreed in December.',
        ])
        ->assertRedirect();

    $plan = PaymentPlan::query()->firstOrFail();
    $plan->load('installments');

    expect($plan->status)->toBe(PaymentPlan::STATUS_ACTIVE)
        ->and($plan->installments_count)->toBe(3)
        ->and($plan->installments)->toHaveCount(3)
        ->and($plan->installments[0]->amount)->toBe('6666.67')
        ->and($plan->installments[2]->amount)->toBe('6666.66')
        ->and($plan->total_amount)->toBe('20000.00');
});

test('a lease cannot have two active plans', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = planOrganization($owner);
    [, , $lease] = planTenancy($organization, $owner);

    $payload = [
        'lease_id' => $lease->id,
        'installments' => 2,
        'starts_on' => now()->toDateString(),
    ];

    $this->actingAs($owner)
        ->post(planUrl($organization, '/payment-plans'), $payload)
        ->assertRedirect();

    $this->actingAs($owner)
        ->post(planUrl($organization, '/payment-plans'), $payload)
        ->assertRedirect();

    assertErrorToast();

    expect(PaymentPlan::query()->count())->toBe(1);
});

test('payments clear installments oldest first and complete the plan', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = planOrganization($owner);
    [, , $lease] = planTenancy($organization, $owner);

    $plan = app(CreatePaymentPlan::class)
        ->handle($owner, $organization, $lease, 2, now()->toDateString());

    app(CreatePayment::class)->handle($owner, $organization->id, [
        'lease_id' => $lease->id,
        'amount' => '15000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
    ]);

    $plan->refresh()->load('installments');

    expect($plan->installments[0]->status)->toBe(PaymentPlanInstallment::STATUS_PAID)
        ->and($plan->installments[0]->paid_amount)->toBe('10000.00')
        ->and($plan->installments[1]->status)->toBe(PaymentPlanInstallment::STATUS_PARTIAL)
        ->and($plan->installments[1]->paid_amount)->toBe('5000.00')
        ->and($plan->status)->toBe(PaymentPlan::STATUS_ACTIVE);

    app(CreatePayment::class)->handle($owner, $organization->id, [
        'lease_id' => $lease->id,
        'amount' => '5000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
    ]);

    $plan->refresh()->load('installments');

    expect($plan->installments[1]->status)->toBe(PaymentPlanInstallment::STATUS_PAID)
        ->and($plan->status)->toBe(PaymentPlan::STATUS_COMPLETED);
});

test('a tenant can start a partial mpesa payment', function () {
    Http::fake([
        '*/oauth/v1/generate*' => Http::response([
            'access_token' => 'plan-token',
            'expires_in' => 3600,
        ]),
        '*stkpush*' => Http::response([
            'ResponseCode' => '0',
            'ResponseDescription' => 'Success',
            'CheckoutRequestID' => 'ws_CO_PLAN_1',
            'MerchantRequestID' => 'm-plan-1',
        ]),
    ]);

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = planOrganization($owner);
    [, , $lease, $tenant] = planTenancy($organization, $owner);

    OrganizationMpesaSetting::create([
        'organization_id' => $organization->id,
        'environment' => 'sandbox',
        'shortcode' => '174379',
        'shortcode_type' => 'paybill',
        'consumer_key' => 'key',
        'consumer_secret' => 'secret',
        'passkey' => 'passkey',
        'status' => 'active',
    ]);

    $this->actingAs($tenant)
        ->post(route('searcher.rent-stk.store', $lease), [
            'amount' => '5000',
        ])
        ->assertRedirect();

    $intent = RentPaymentIntent::query()->firstOrFail();

    expect($intent->amount)->toBe('5000.00');
});

test('the tenant payments page exposes the plan schedule', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = planOrganization($owner);
    [, , $lease, $tenant] = planTenancy($organization, $owner);

    app(CreatePaymentPlan::class)
        ->handle($owner, $organization, $lease, 3, now()->toDateString());

    $this->actingAs($tenant)
        ->get(route('searcher.payments.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('searcher/payments')
            ->where('leases.0.payment_plan.installments_count', 3)
            ->has('leases.0.payment_plan.schedule', 3));
});

test('deleting a payment recomputes the plan instead of leaving it completed', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = planOrganization($owner);
    [, , $lease] = planTenancy($organization, $owner);

    $plan = app(CreatePaymentPlan::class)
        ->handle($owner, $organization, $lease, 2, now()->toDateString());

    $first = app(CreatePayment::class)->handle($owner, $organization->id, [
        'lease_id' => $lease->id,
        'amount' => '10000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
    ]);

    $second = app(CreatePayment::class)->handle($owner, $organization->id, [
        'lease_id' => $lease->id,
        'amount' => '10000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
    ]);

    expect($plan->fresh()->status)->toBe(PaymentPlan::STATUS_COMPLETED);

    app(DeletePayment::class)->handle($second);

    $plan->refresh()->load('installments');

    expect($plan->status)->toBe(PaymentPlan::STATUS_ACTIVE)
        ->and($plan->installments[0]->status)->toBe(PaymentPlanInstallment::STATUS_PAID)
        ->and($plan->installments[1]->status)->toBe(PaymentPlanInstallment::STATUS_PENDING)
        ->and($plan->installments[1]->paid_amount)->toBe('0.00');

    expect($first->fresh())->not->toBeNull();
});
