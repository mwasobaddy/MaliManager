<?php

use App\Mail\OperationalNoticeMail;
use App\Models\ApiKey;
use App\Models\EnterpriseInquiry;
use App\Models\Organization;
use App\Models\PaymentAttempt;
use App\Models\Plan;
use App\Models\Unit;
use App\Models\User;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function apiOrg(User $owner): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'API Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
    $organization->update(['settings' => ['list_publicly' => true]]);

    return $organization;
}

function apiUnit(Organization $organization): Unit
{
    $property = $organization->properties()->create([
        'name' => 'List Court',
        'slug' => 'list-court-'.Str::random(6),
        'status' => 'active',
        'created_by' => $organization->users()->first()->id,
    ]);

    return Unit::factory()->create(['property_id' => $property->id, 'name' => 'A1', 'status' => 'vacant']);
}

function apiKeyFor(User $owner, array $overrides = []): array
{
    $plain = 'mm_'.Str::random(48);

    $key = ApiKey::create(array_merge([
        'user_id' => $owner->id,
        'name' => 'Partner',
        'prefix' => mb_substr($plain, 0, 8),
        'token_hash' => hash('sha256', $plain),
        'scopes' => [ApiKey::SCOPE_LISTINGS_READ],
        'quota_per_day' => 1000,
    ], $overrides));

    return [$key, $plain];
}

test('versioned listings need a scoped key', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    apiUnit(apiOrg($owner));

    $this->getJson('/api/v1/listings')->assertStatus(401);
    $this->getJson('/api/v1/listings', ['Authorization' => 'Bearer wrong'])->assertStatus(401);

    [, $unscopedPlain] = apiKeyFor($owner, ['scopes' => []]);
    $this->getJson('/api/v1/listings', ['Authorization' => 'Bearer '.$unscopedPlain])->assertStatus(403);

    [, $revokedPlain] = apiKeyFor($owner, ['revoked_at' => now()]);
    $this->getJson('/api/v1/listings', ['Authorization' => 'Bearer '.$revokedPlain])->assertStatus(401);
});

test('a valid key lists units, counts quota, and caches', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    apiUnit(apiOrg($owner));
    [$key, $plain] = apiKeyFor($owner);

    $response = $this->getJson('/api/v1/listings', ['Authorization' => "Bearer {$plain}"]);

    $response->assertOk()
        ->assertJsonPath('data.0.name', 'A1')
        ->assertHeader('X-Api-Version', 'v1');

    expect($response->headers->get('Cache-Control'))->toContain('s-maxage=300')
        ->and($response->headers->get('Cache-Control'))->toContain('max-age=60')
        ->and($key->fresh()->quota_used)->toBe(1)
        ->and($key->fresh()->last_used_at)->not->toBeNull();
});

test('quota breach answers 429 with an upgrade hint, not silence', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    apiUnit(apiOrg($owner));
    [$key, $plain] = apiKeyFor($owner, ['quota_per_day' => 1]);

    $this->getJson('/api/v1/listings', ['Authorization' => "Bearer {$plain}"])->assertOk();

    $this->getJson('/api/v1/listings', ['Authorization' => "Bearer {$plain}"])
        ->assertStatus(429)
        ->assertJsonPath('hint', 'Talk to us about a partner plan to raise your quota.')
        ->assertJsonStructure(['message', 'quota_per_day', 'resets_at', 'hint']);
});

test('the anonymous endpoint keeps working under a tighter throttle', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    apiUnit(apiOrg($owner));

    $this->getJson('/api/listings')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'A1');
});

test('enterprise plans cannot be confirmed with one tap', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Big Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
    $organization->properties()->create([
        'name' => 'Block', 'slug' => 'block-x1', 'status' => 'active', 'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->from('https://malimanager.test/setup/plan')
        ->post('https://malimanager.test/setup/plan', [
            'plan_slug' => 'enterprise',
            'notification_channel' => 'email',
        ])
        ->assertRedirect();

    assertErrorToast();
});

test('asking for an enterprise call records an inquiry and notifies admins', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $admin = User::factory()->create(['onboarded_at' => now()]);
    $admin->assignRole('admin');
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Big Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
    $organization->properties()->create([
        'name' => 'Block', 'slug' => 'block-y1', 'status' => 'active', 'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->from('https://malimanager.test/setup/plan')
        ->post('https://malimanager.test/setup/enterprise-inquiry', [
            'phone' => '+254700000001',
            'notes' => 'Forty units, need keys.',
        ])
        ->assertRedirect();

    $inquiry = EnterpriseInquiry::firstOrFail();

    expect($inquiry->organization_id)->toBe($organization->id)
        ->and($inquiry->status)->toBe(EnterpriseInquiry::STATUS_NEW);

    Mail::assertSent(OperationalNoticeMail::class);
});

test('failed billing attempts surface a reason for retry', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Billed Estates',
        plan: Plan::where('slug', 'starter')->firstOrFail(),
    );
    $organization->properties()->create([
        'name' => 'Block', 'slug' => 'block-z1', 'status' => 'active', 'created_by' => $owner->id,
    ]);

    PaymentAttempt::create([
        'organization_id' => $organization->id,
        'plan_id' => $organization->plan_id,
        'amount' => '2500.00',
        'currency' => 'KES',
        'gateway' => 'mpesa',
        'status' => 'failed',
        'meta' => ['result_description' => 'Insufficient funds'],
    ]);

    $domain = $organization->tenant->domains()->first();
    $url = "http://{$domain->domain}/billing";

    $this->actingAs($owner)
        ->get($url)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('billing.failed_attempt.gateway', 'mpesa')
            ->where('billing.failed_attempt.reason', 'Insufficient funds'));
});

test('tenant provisioning validates domains before touching anything', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = apiOrg($owner);

    $this->artisan('tenant:provision', ['organization' => $organization->id, '--domain' => 'malimanager.test'])
        ->assertFailed();

    $this->artisan('tenant:provision', ['organization' => 999999])
        ->assertFailed();

    $stored = DB::table('tenants')->where('id', $organization->tenant_id)->value('data');
    $decoded = is_string($stored) ? json_decode($stored, true) : (array) $stored;

    expect($decoded['provisioned_database'] ?? null)->toBeNull();
});

test('openapi documentation describes the versioned listings', function () {
    $response = $this->get('/api/openapi.yaml');

    $response->assertOk();
    expect($response->streamedContent())
        ->toContain('/v1/listings')
        ->toContain('listings:read');
});
