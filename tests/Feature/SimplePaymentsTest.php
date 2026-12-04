<?php

use App\Models\Lease;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\OrganizationMpesaSetting;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\RentPaymentIntent;
use App\Models\Unit;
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

function simplePayOrg(User $owner): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Pay Rentals',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => 'simple',
        'currency' => 'KES',
    ]);
    $organization->save();

    return $organization;
}

function simplePayUrl(Organization $organization, string $path): string
{
    return 'http://'.$organization->tenant->domains()->value('domain').$path;
}

function configureSimpleMpesa(Organization $organization): void
{
    OrganizationMpesaSetting::create([
        'organization_id' => $organization->id,
        'environment' => 'sandbox',
        'shortcode' => '174379',
        'shortcode_type' => 'paybill',
        'consumer_key' => 'test-key',
        'consumer_secret' => 'test-secret',
        'passkey' => 'test-passkey',
        'status' => 'active',
    ]);
}

function fakeSimpleMpesaHttp(): void
{
    Http::fake([
        '*/oauth/v1/generate*' => Http::response([
            'access_token' => 'rent-token',
            'expires_in' => 3600,
        ]),
        '*stkpush*' => Http::response([
            'ResponseCode' => '0',
            'ResponseDescription' => 'Success. Request accepted for processing',
            'CheckoutRequestID' => 'ws_CO_RENT_1',
            'MerchantRequestID' => 'm-rent-1',
        ]),
        '*registerurl*' => Http::response([
            'ResponseCode' => '0',
            'ResponseDescription' => 'Success. Request accepted for processing',
        ]),
    ]);
}

/**
 * @return array{property: Property, unit: Unit, lease: Lease, tenant: User}
 */
function simplePayTenancy(Organization $organization, User $owner): array
{
    $property = $organization->properties()->create([
        'name' => 'Pay House',
        'slug' => Str::slug('Pay House'),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    $unit = $property->units()->create([
        'name' => 'P-1',
        'status' => 'occupied',
        'rent_amount' => 20000,
        'rent_frequency' => 'monthly',
        'created_by' => $owner->id,
    ]);

    $person = Person::create([
        'first_name' => 'Payer',
        'last_name' => 'Tenant',
        'phone' => '+254712345678',
        'status' => 'active',
    ]);

    $tenant = User::factory()->create([
        'person_id' => $person->id,
        'phone' => '+254712345678',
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
        'starts_at' => now()->startOfMonth()->toDateString(),
        'rent_amount' => 20000,
        'rent_frequency' => 'monthly',
        'currency' => 'KES',
        'status' => 'active',
    ]);

    return ['property' => $property, 'unit' => $unit, 'lease' => $lease, 'tenant' => $tenant];
}

function rentCallbackPayload(string $checkoutId, int $resultCode = 0): array
{
    $payload = [
        'Body' => [
            'stkCallback' => [
                'MerchantRequestID' => 'm-rent-1',
                'CheckoutRequestID' => $checkoutId,
                'ResultCode' => $resultCode,
                'ResultDesc' => $resultCode === 0 ? 'Success' : 'Cancelled',
            ],
        ],
    ];

    if ($resultCode === 0) {
        $payload['Body']['stkCallback']['CallbackMetadata'] = [
            'Item' => [
                ['Name' => 'Amount', 'Value' => 20000],
                ['Name' => 'MpesaReceiptNumber', 'Value' => 'RENTRCPT1'],
                ['Name' => 'PhoneNumber', 'Value' => 254712345678],
            ],
        ];
    }

    return $payload;
}

test('the tenant portal exposes pay now for an outstanding lease', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);
    configureSimpleMpesa($organization);
    $data = simplePayTenancy($organization, $owner);

    $this->actingAs($data['tenant'])
        ->get(route('searcher.rentals'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('searcher/rentals')
            ->where('leases.0.can_stk', true));
});

test('a tenant can start a rent STK push for their own lease', function () {
    fakeSimpleMpesaHttp();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);
    configureSimpleMpesa($organization);
    $data = simplePayTenancy($organization, $owner);

    $this->actingAs($data['tenant'])
        ->post(route('searcher.rent-stk.store', $data['lease']))
        ->assertRedirect();

    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'stkpush')
        && $request['Amount'] === 20000
        && $request['PhoneNumber'] === '254712345678'
        && str_contains((string) $request['CallBackURL'], '/payments/stk/callback')
        && $request['BusinessShortCode'] === '174379');

    $this->assertDatabaseHas('rent_payment_intents', [
        'lease_id' => $data['lease']->id,
        'status' => 'pending',
        'checkout_request_id' => 'ws_CO_RENT_1',
        'amount' => '20000.00',
    ]);
});

test('a rent STK callback creates one payment and is idempotent', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);
    $data = simplePayTenancy($organization, $owner);

    $intent = RentPaymentIntent::create([
        'organization_id' => $organization->id,
        'lease_id' => $data['lease']->id,
        'occupant_id' => $data['lease']->occupant_id,
        'user_id' => $data['tenant']->id,
        'amount' => '20000.00',
        'currency' => 'KES',
        'phone' => '254712345678',
        'status' => 'pending',
        'checkout_request_id' => 'ws_CO_RENT_1',
    ]);

    $url = simplePayUrl($organization, '/payments/stk/callback');

    $this->post($url, rentCallbackPayload('ws_CO_RENT_1'))->assertOk();
    $this->post($url, rentCallbackPayload('ws_CO_RENT_1'))->assertOk();

    expect($intent->fresh()->status)->toBe('succeeded')
        ->and($intent->fresh()->payment_id)->not->toBeNull()
        ->and(Payment::where('lease_id', $data['lease']->id)->count())->toBe(1)
        ->and(Payment::where('mpesa_receipt', 'RENTRCPT1')->exists())->toBeTrue();
});

test('a cancelled rent STK callback records failure without a payment', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);
    $data = simplePayTenancy($organization, $owner);

    $intent = RentPaymentIntent::create([
        'organization_id' => $organization->id,
        'lease_id' => $data['lease']->id,
        'amount' => '20000.00',
        'currency' => 'KES',
        'phone' => '254712345678',
        'status' => 'pending',
        'checkout_request_id' => 'ws_CO_RENT_CANCEL',
    ]);

    $this->post(
        simplePayUrl($organization, '/payments/stk/callback'),
        rentCallbackPayload('ws_CO_RENT_CANCEL', 1032),
    )->assertOk();

    expect($intent->fresh()->status)->toBe('failed')
        ->and(Payment::count())->toBe(0);
});

test('c2b matching uses the unit account reference before the phone', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);
    $data = simplePayTenancy($organization, $owner);

    $this->postJson(simplePayUrl($organization, '/payments/c2b/confirm'), [
        'TransID' => 'C2BREF1',
        'TransAmount' => 20000,
        'MSISDN' => '254700000000',
        'BillRefNumber' => 'P-1',
        'FirstName' => 'Payer',
        'TransTime' => now()->format('YmdHis'),
    ])->assertOk();

    $payment = Payment::where('mpesa_receipt', 'C2BREF1')->firstOrFail();

    expect($payment->lease_id)->toBe($data['lease']->id)
        ->and($payment->status)->toBe('received')
        ->and($payment->mpesa_bill_ref)->toBe('P-1');
});

test('the simple money page branches and the owner can save payment details', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);
    simplePayTenancy($organization, $owner);

    $this->actingAs($owner)
        ->get(simplePayUrl($organization, '/payments'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/money')
            ->where('summary.count', 0));

    $this->actingAs($owner)
        ->put(simplePayUrl($organization, '/payments/setup'), [
            'paybill_number' => '522522',
            'account_reference' => 'P-1',
            'till_number' => '555666',
            'notes' => 'Rent due by the 5th',
        ])
        ->assertRedirect();

    expect($organization->fresh()->paymentDetails()['paybill_number'])->toBe('522522');

    fakeSimpleMpesaHttp();

    $this->actingAs($owner)
        ->put(simplePayUrl($organization, '/payments/setup/mpesa'), [
            'environment' => 'sandbox',
            'shortcode' => '174379',
            'shortcode_type' => 'paybill',
            'consumer_key' => 'key-1',
            'consumer_secret' => 'secret-1',
            'passkey' => 'pass-1',
        ])
        ->assertRedirect();

    $setting = $organization->fresh()->mpesaSetting;

    expect($setting?->isConfigured())->toBeTrue()
        ->and($setting?->c2bRegistered())->toBeTrue()
        ->and($setting?->c2b_confirmation_url)->toContain('/payments/c2b/confirm')
        ->and($setting?->c2b_validation_url)->toContain('/payments/c2b/validate');
});

test('an owner allocates an unmatched mpesa receipt to a tenant', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);
    $data = simplePayTenancy($organization, $owner);

    $payment = Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => null,
        'occupant_id' => null,
        'amount' => '20000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'mpesa',
        'reference' => 'SUSPENSE1',
        'mpesa_receipt' => 'SUSPENSE1',
        'status' => 'pending',
        'type' => 'rent',
        'created_by' => null,
    ]);

    $this->actingAs($owner)
        ->get(simplePayUrl($organization, '/payments'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('unmatched.count', 1)
            ->where('unmatched.rows.0.id', $payment->id));

    $this->actingAs($owner)
        ->post(simplePayUrl($organization, '/payments/'.$payment->id.'/allocate'), [
            'lease_id' => $data['lease']->id,
        ])
        ->assertRedirect();

    $payment->refresh();

    expect($payment->lease_id)->toBe($data['lease']->id)
        ->and($payment->occupant_id)->toBe($data['lease']->occupant_id)
        ->and($payment->status)->toBe('received');
});

test('an unmatched receipt cannot be allocated to another organization lease', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);
    simplePayTenancy($organization, $owner);

    $otherOwner = User::factory()->create(['onboarded_at' => now()]);
    $otherOrganization = simplePayOrg($otherOwner);
    $other = simplePayTenancy($otherOrganization, $otherOwner);

    $payment = Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => null,
        'amount' => '5000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'mpesa',
        'reference' => 'SUSPENSE2',
        'mpesa_receipt' => 'SUSPENSE2',
        'status' => 'pending',
        'type' => 'rent',
    ]);

    $this->actingAs($owner)
        ->post(simplePayUrl($organization, '/payments/'.$payment->id.'/allocate'), [
            'lease_id' => $other['lease']->id,
        ])
        ->assertRedirect();

    assertErrorToast();

    expect($payment->fresh()->lease_id)->toBeNull()
        ->and($payment->fresh()->status)->toBe('pending');
});

test('registration payload points at the tenant domain and can be repeated', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);
    configureSimpleMpesa($organization);
    fakeSimpleMpesaHttp();

    $this->actingAs($owner)
        ->post(simplePayUrl($organization, '/payments/setup/mpesa/register'))
        ->assertRedirect();

    $domain = $organization->tenant->domains()->value('domain');

    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'registerurl')
        && $request['ShortCode'] === '174379'
        && $request['ConfirmationURL'] === "http://{$domain}/payments/c2b/confirm"
        && $request['ValidationURL'] === "http://{$domain}/payments/c2b/validate");

    expect($organization->fresh()->mpesaSetting?->c2bRegistered())->toBeTrue();
});

test('a failed c2b registration leaves the credentials saved with the reason', function () {
    Http::fake([
        '*/oauth/v1/generate*' => Http::response([
            'access_token' => 'rent-token',
            'expires_in' => 3600,
        ]),
        '*registerurl*' => Http::response([
            'ResponseCode' => '1',
            'ResponseDescription' => 'Shortcode not allowed.',
        ], 400),
    ]);

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);

    $this->actingAs($owner)
        ->put(simplePayUrl($organization, '/payments/setup/mpesa'), [
            'environment' => 'sandbox',
            'shortcode' => '174379',
            'shortcode_type' => 'paybill',
            'consumer_key' => 'key-1',
            'consumer_secret' => 'secret-1',
            'passkey' => 'pass-1',
        ])
        ->assertRedirect();

    $setting = $organization->fresh()->mpesaSetting;

    expect($setting?->isConfigured())->toBeTrue()
        ->and($setting?->c2bRegistered())->toBeFalse()
        ->and($setting?->c2b_registration_status)->toBe('failed')
        ->and($setting?->c2b_registration_message)->toBe('Shortcode not allowed.');
});

test('the c2b validation endpoint accepts the payment', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);

    $this->postJson(simplePayUrl($organization, '/payments/c2b/validate'))
        ->assertOk()
        ->assertJson(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
});
