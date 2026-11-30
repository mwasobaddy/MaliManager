<?php

use App\Actions\Payments\AutoMatchPayment;
use App\Actions\Payments\RecordMpesaC2b;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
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

function makeReconOrg(User $owner): Organization
{
    return app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Recon Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
}

function makeReconLease(Organization $org, string $phone, string $rent = '15000.00'): Lease
{
    $property = $org->properties()->create([
        'name' => 'Block '.Str::random(4),
        'slug' => Str::slug('Block '.Str::random(6)),
        'status' => 'active',
        'created_by' => $org->users()->first()->id,
    ]);
    $unit = $property->units()->create([
        'name' => 'U1',
        'status' => 'occupied',
        'created_by' => $org->users()->first()->id,
    ]);
    $person = Person::create([
        'first_name' => 'Tenant',
        'last_name' => Str::random(5),
        'phone' => $phone,
    ]);

    return Lease::create([
        'person_id' => $person->id,
        'organization_id' => $org->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'starts_at' => '2026-01-01',
        'rent_amount' => $rent,
        'rent_frequency' => 'monthly',
        'currency' => 'KES',
        'status' => 'active',
    ]);
}

function c2bPayload(array $overrides = []): array
{
    return [
        'trans_id' => 'TX'.Str::upper(Str::random(8)),
        'amount' => '15000.00',
        'msisdn' => '254712345678',
        'bill_ref' => null,
        'sender' => 'Tenant One',
        'trans_time' => '2026-11-30 10:00:00',
        ...$overrides,
    ];
}

test('c2b receipt lands in suspense as pending and unlinked', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = makeReconOrg($owner);

    $payment = app(RecordMpesaC2b::class)->handle((int) $org->id, c2bPayload());

    expect($payment->status)->toBe('pending')
        ->and($payment->lease_id)->toBeNull()
        ->and($payment->mpesa_receipt)->toBe($payment->reference)
        ->and($payment->currency)->toBe('KES');
});

test('duplicate c2b callback never double-posts', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = makeReconOrg($owner);
    $payload = c2bPayload(['trans_id' => 'TXDUP001']);

    $first = app(RecordMpesaC2b::class)->handle((int) $org->id, $payload);
    $second = app(RecordMpesaC2b::class)->handle((int) $org->id, $payload);

    expect($second->id)->toBe($first->id);
    expect(Payment::where('organization_id', $org->id)->where('mpesa_receipt', 'TXDUP001')->count())->toBe(1);
});

test('phone plus exact rent auto-matches a single lease', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = makeReconOrg($owner);
    $lease = makeReconLease($org, '+254712345678');

    $payment = app(RecordMpesaC2b::class)->handle((int) $org->id, c2bPayload(['msisdn' => '254712345678']));

    expect($payment->refresh()->status)->toBe('received')
        ->and($payment->lease_id)->toBe($lease->id);
    expect((float) Payment::where('organization_id', $org->id)->where('status', 'received')->sum('amount'))->toBe(15000.00);
});

test('ambiguous or mismatched receipts stay in suspense', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = makeReconOrg($owner);
    makeReconLease($org, '+254712345678');
    makeReconLease($org, '+254712345678', '15000.00');

    // Two candidates with the same phone and rent: no auto-match.
    $ambiguous = app(RecordMpesaC2b::class)->handle((int) $org->id, c2bPayload());
    expect($ambiguous->refresh()->status)->toBe('pending')
        ->and($ambiguous->lease_id)->toBeNull();

    // Unknown phone: no candidates at all.
    $unknown = app(RecordMpesaC2b::class)->handle(
        (int) $org->id,
        c2bPayload(['trans_id' => 'TXNOCAND1', 'msisdn' => '254700000001'])
    );
    expect($unknown->refresh()->status)->toBe('pending')
        ->and($unknown->lease_id)->toBeNull();

    // Wrong amount: partial payment stays for manual splitting.
    $partial = app(RecordMpesaC2b::class)->handle(
        (int) $org->id,
        c2bPayload(['trans_id' => 'TXPARTIAL1', 'amount' => '5000.00'])
    );
    expect($partial->refresh()->status)->toBe('pending')
        ->and($partial->lease_id)->toBeNull();
});

test('auto-match reports candidate counts without linking', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $org = makeReconOrg($owner);
    makeReconLease($org, '+254712345678');

    $payment = Payment::create([
        'organization_id' => $org->id,
        'lease_id' => null,
        'amount' => '15000.00',
        'currency' => 'KES',
        'paid_on' => today()->toDateString(),
        'method' => 'mpesa',
        'reference' => 'TXMANUAL1',
        'mpesa_receipt' => 'TXMANUAL1',
        'status' => 'pending',
        'type' => 'rent',
    ]);

    $missing = app(AutoMatchPayment::class)->handle($payment, '254799999999');
    expect($missing)->toBe(['matched' => false, 'candidates' => 0]);

    $found = app(AutoMatchPayment::class)->handle($payment, '254712345678');
    expect($found)->toBe(['matched' => true, 'candidates' => 1]);
    expect($payment->refresh()->status)->toBe('received');
});
