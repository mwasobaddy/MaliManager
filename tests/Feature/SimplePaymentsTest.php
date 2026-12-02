<?php

use App\Models\Lease;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\RentPaymentIntent;
use App\Models\Unit;
use App\Models\User;
use App\Services\TenantService;
use Botnetdobbs\Mpesa\Contracts\Client;
use Botnetdobbs\Mpesa\Contracts\Response;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

class SimplePayFakeResponse implements Response
{
    public function __construct(private object $data, private bool $ok = true, private string $description = '') {}

    public function getData(): object
    {
        return $this->data;
    }

    public function isSuccessful(): bool
    {
        return $this->ok;
    }

    public function getResponseCode(): int
    {
        return $this->ok ? 0 : 1;
    }

    public function getResponseDescription(): string
    {
        return $this->description;
    }

    public function getResultCode(): int
    {
        return $this->ok ? 0 : 1;
    }

    public function getResultDescription(): string
    {
        return $this->description;
    }
}

class SimplePayFakeClient implements Client
{
    public ?array $lastPush = null;

    public function stkPush(array $data): Response
    {
        $this->lastPush = $data;

        return new SimplePayFakeResponse((object) [
            'CheckoutRequestID' => 'ws_CO_RENT_1',
            'MerchantRequestID' => 'm-rent-1',
        ]);
    }

    public function stkQuery(array $data): Response
    {
        throw new RuntimeException('unused');
    }

    public function b2c(array $data): Response
    {
        throw new RuntimeException('unused');
    }

    public function b2b(array $data): Response
    {
        throw new RuntimeException('unused');
    }

    public function c2bRegister(array $data): Response
    {
        throw new RuntimeException('unused');
    }

    public function c2bSimulate(array $data): Response
    {
        throw new RuntimeException('unused');
    }

    public function accountBalance(array $data): Response
    {
        throw new RuntimeException('unused');
    }

    public function reversal(array $data): Response
    {
        throw new RuntimeException('unused');
    }

    public function transactionStatus(array $data): Response
    {
        throw new RuntimeException('unused');
    }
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
    config()->set('services.mpesa.shortcode', '174379');

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);
    $data = simplePayTenancy($organization, $owner);

    $this->actingAs($data['tenant'])
        ->get(route('searcher.rentals'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('searcher/rentals')
            ->where('stk_available', true)
            ->where('leases.0.can_stk', true));
});

test('a tenant can start a rent STK push for their own lease', function () {
    config()->set('services.mpesa.shortcode', '174379');
    $fake = new SimplePayFakeClient;
    app()->bind(Client::class, fn () => $fake);

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = simplePayOrg($owner);
    $data = simplePayTenancy($organization, $owner);

    $this->actingAs($data['tenant'])
        ->post(route('searcher.rent-stk.store', $data['lease']))
        ->assertRedirect();

    expect($fake->lastPush['Amount'])->toBe(20000)
        ->and($fake->lastPush['PhoneNumber'])->toBe('254712345678')
        ->and($fake->lastPush['CallBackURL'])->toContain('/payments/stk/callback');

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
});
