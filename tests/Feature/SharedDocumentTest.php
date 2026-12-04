<?php

use App\Models\Lease;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\User;
use App\Services\DocumentSharing;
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

function sharedOrganization(User $owner): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Shared Rentals',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => 'simple',
        'currency' => 'KES',
    ]);
    $organization->save();

    return $organization;
}

function sharedLease(Organization $organization, User $owner, User $tenant): Lease
{
    $property = $organization->properties()->create([
        'name' => 'Shared House',
        'slug' => Str::slug('Shared House').'-'.$organization->id,
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    $unit = $property->units()->create([
        'name' => 'S-1',
        'status' => 'occupied',
        'rent_amount' => 12000,
        'rent_frequency' => 'monthly',
        'created_by' => $owner->id,
    ]);

    $person = Person::create([
        'first_name' => 'Shared',
        'last_name' => 'Tenant',
        'email' => $tenant->email,
        'phone' => '+254722000999',
        'status' => 'active',
    ]);
    $tenant->forceFill(['person_id' => $person->id])->save();

    $occupant = Occupant::create([
        'organization_id' => $organization->id,
        'person_id' => $person->id,
        'status' => 'active',
    ]);
    $occupant->units()->attach($unit->id, ['created_by' => $owner->id]);

    return Lease::create([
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
        'agreement_text' => '<p>{{occupant_name}} rents {{unit_name}} at {{property_name}}.</p>',
        'status' => 'active',
    ]);
}

function sharedPayment(Organization $organization, Lease $lease): Payment
{
    return Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => '12000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
        'type' => 'rent',
    ]);
}

test('a token receipt opens without a login and exposes a pdf link', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = sharedOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = sharedLease($organization, $owner, $tenant);
    $payment = sharedPayment($organization, $lease);
    $share = app(DocumentSharing::class)->for($payment, $owner);

    $this->get(route('shared.documents.show', $share->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('organisation/payments/receipt')
            ->where('amount', '12000.00')
            ->where('pdfUrl', route('shared.documents.pdf', $share->token)));
});

test('a token agreement renders the merged agreement', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = sharedOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = sharedLease($organization, $owner, $tenant);
    $share = app(DocumentSharing::class)->for($lease, $owner);

    $this->get(route('shared.documents.show', $share->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('shared/agreement')
            ->where('agreementHtml', '<p>Shared Tenant rents S-1 at Shared House.</p>'));
});

test('revoked and expired tokens are refused', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = sharedOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = sharedLease($organization, $owner, $tenant);
    $payment = sharedPayment($organization, $lease);

    $revoked = app(DocumentSharing::class)->for($payment, $owner);
    app(DocumentSharing::class)->revoke($revoked);

    $this->get(route('shared.documents.show', $revoked->token))->assertNotFound();

    $expired = app(DocumentSharing::class)->for($payment, $owner);
    $expired->forceFill(['expires_at' => now()->subMinute()])->save();

    $this->get(route('shared.documents.show', $expired->token))->assertNotFound();
});

test('an owner can revoke a share link from settings', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = sharedOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = sharedLease($organization, $owner, $tenant);
    $payment = sharedPayment($organization, $lease);
    $share = app(DocumentSharing::class)->for($payment, $owner);

    $domain = $organization->tenant->domains()->first()->domain;

    $this->actingAs($owner)
        ->delete("http://{$domain}/document-shares/{$share->id}")
        ->assertRedirect();

    $this->get(route('shared.documents.show', $share->token))->assertNotFound();
});

test('the shared document downloads a real pdf', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = sharedOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = sharedLease($organization, $owner, $tenant);

    $receipt = app(DocumentSharing::class)->for(sharedPayment($organization, $lease), $owner);
    $receiptResponse = $this->get(route('shared.documents.pdf', $receipt->token));

    $receiptResponse->assertOk();
    expect($receiptResponse->headers->get('content-type'))->toContain('application/pdf')
        ->and($receiptResponse->getContent())->toStartWith('%PDF');

    $agreement = app(DocumentSharing::class)->for($lease, $owner);
    $agreementResponse = $this->get(route('shared.documents.pdf', $agreement->token));

    $agreementResponse->assertOk();
    expect($agreementResponse->headers->get('content-type'))->toContain('application/pdf');
});

test('share urls, pdf urls and revoke urls are exposed where they belong', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = sharedOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = sharedLease($organization, $owner, $tenant);
    sharedPayment($organization, $lease);

    $domain = $organization->tenant->domains()->first()->domain;

    $this->actingAs($owner)
        ->get("http://{$domain}/payments")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('payments.0.share_url', fn ($url) => str_contains($url, '/share/'))
            ->where('payments.0.pdf_url', fn ($url) => str_contains($url, '/pdf'))
            ->where('payments.0.revoke_url', fn ($url) => str_contains($url, '/document-shares/')));

    $this->actingAs($tenant)
        ->get(route('searcher.rentals'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('receipts.0.share_url', fn ($url) => str_contains($url, '/share/'))
            ->where('receipts.0.pdf_url', fn ($url) => str_contains($url, '/pdf'))
            ->where('leases.0.agreement_pdf_url', fn ($url) => str_contains($url, '/pdf')));
});

test('shared receipts and agreements use the property letterhead', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = sharedOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = sharedLease($organization, $owner, $tenant);

    $organization->settings = [
        ...($organization->settings ?? []),
        'statement_brand' => [
            'display_name' => 'Shared Lettings',
            'phone' => '+254700111222',
            'footer' => 'Thank you for your business.',
        ],
    ];
    $organization->save();

    $payment = Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => '12000.00',
        'currency' => 'KES',
        'paid_on' => '2026-01-10',
        'method' => 'cash',
        'status' => 'received',
        'type' => 'rent',
    ]);

    $receipt = app(DocumentSharing::class)->for($payment, $owner);

    $this->get(route('shared.documents.show', $receipt->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('organisation/payments/receipt')
            ->where('branding.display_name', 'Shared Lettings')
            ->where('branding.phone', '+254700111222'));

    $lease->forceFill(['agreement_text' => '<p>Quiet hours after 10pm.</p>'])->save();

    $agreement = app(DocumentSharing::class)->for($lease->fresh(), $owner);

    $this->get(route('shared.documents.show', $agreement->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('shared/agreement')
            ->where('branding.display_name', 'Shared Lettings')
            ->where('branding.footer', 'Thank you for your business.'));

    $this->get(route('shared.documents.pdf', $agreement->token))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});
