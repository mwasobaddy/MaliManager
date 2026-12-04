<?php

use App\Actions\PaymentPlans\CreatePaymentPlan;
use App\Jobs\SendTenantStatementJob;
use App\Models\Lease;
use App\Models\LeaseAdditionalCharge;
use App\Models\Notification;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\StatementDelivery;
use App\Models\User;
use App\Services\DocumentSharing;
use App\Services\NotificationService;
use App\Services\TenantService;
use App\Services\TenantStatementService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function statementOrganization(User $owner): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Statement Rentals',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => 'simple',
        'currency' => 'KES',
    ]);
    $organization->save();

    return $organization;
}

function statementUrl(Organization $organization, string $path): string
{
    return 'http://'.$organization->tenant->domains()->value('domain').$path;
}

function statementLease(Organization $organization, User $owner, ?User $tenant, string $unitName = 'S-1'): Lease
{
    $property = $organization->properties()->create([
        'name' => 'Statement House',
        'slug' => Str::slug('Statement House '.$unitName).'-'.$organization->id,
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
        'first_name' => 'Statement',
        'last_name' => 'Tenant',
        'email' => $tenant?->email,
        'phone' => $tenant?->phone,
        'status' => 'active',
    ]);

    if ($tenant !== null) {
        $tenant->forceFill(['person_id' => $person->id, 'phone' => '+254722333444'])->save();
    }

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
        'rent_amount' => 10000,
        'rent_frequency' => 'monthly',
        'currency' => 'KES',
        'starts_at' => now()->subMonth()->toDateString(),
        'status' => 'active',
    ]);
}

test('a statement totals rent, extras, payments and plan progress', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = statementOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = statementLease($organization, $owner, $tenant);

    LeaseAdditionalCharge::create([
        'organization_id' => $organization->id,
        'lease_id' => $lease->id,
        'name' => 'Garbage',
        'kind' => 'fixed',
        'amount' => '500.00',
        'currency' => 'KES',
        'is_active' => true,
    ]);
    LeaseAdditionalCharge::create([
        'organization_id' => $organization->id,
        'lease_id' => $lease->id,
        'name' => 'Water',
        'kind' => 'one_time',
        'amount' => '1500.00',
        'currency' => 'KES',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => '4000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
        'type' => 'rent',
    ]);

    app(CreatePaymentPlan::class)
        ->handle($owner, $organization, $lease, 2, now()->toDateString());

    $this->actingAs($owner)
        ->get(statementUrl($organization, '/statements?year='.now()->year.'&month='.now()->month))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/statements')
            ->has('statements', 1)
            ->where('statements.0.tenant_name', 'Statement Tenant')
            ->where('statements.0.rent', '10000.00')
            ->where('statements.0.fixed_charges', '500.00')
            ->where('statements.0.charges_total', '12000.00')
            ->where('statements.0.paid_total', '4000.00')
            ->where('statements.0.plan.installments_count', 2)
            ->where('statements.0.share_url', fn ($url) => str_contains($url, '/share/')));
});

test('a statement share link opens and downloads a pdf', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = statementOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = statementLease($organization, $owner, $tenant);

    $share = app(DocumentSharing::class)
        ->forStatement($lease, now()->year, now()->month, $owner);

    $this->get(route('shared.documents.show', $share->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('shared/statement')
            ->where('tenant_name', 'Statement Tenant')
            ->where('charges_total', '10000.00'));

    $this->get(route('shared.documents.pdf', $share->token))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('an owner queues the month statement for every reachable tenant', function () {
    Mail::fake();
    Queue::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = statementOrganization($owner);
    $reachable = User::factory()->create(['onboarded_at' => now()]);
    statementLease($organization, $owner, $reachable, 'S-1');
    statementLease($organization, $owner, null, 'S-2');

    $this->actingAs($owner)
        ->post(statementUrl($organization, '/statements/send'), [
            'year' => now()->year,
            'month' => now()->month,
        ])
        ->assertRedirect();

    Queue::assertPushed(SendTenantStatementJob::class, 1);

    $delivery = StatementDelivery::query()
        ->where('recipient_user_id', $reachable->id)
        ->firstOrFail();
    $skipped = StatementDelivery::query()
        ->where('status', StatementDelivery::STATUS_SKIPPED)
        ->firstOrFail();

    expect($delivery->status)->toBe(StatementDelivery::STATUS_QUEUED)
        ->and($skipped->error)->toContain('No phone or email');

    (new SendTenantStatementJob($delivery->id))->handle(
        app(TenantStatementService::class),
        app(NotificationService::class),
    );

    $notice = Notification::query()
        ->where('user_id', $reachable->id)
        ->where('event', 'operational_notice')
        ->firstOrFail();

    expect($notice->body)->toContain('statement is ready')
        ->and($notice->body)->toContain('/share/')
        ->and($delivery->fresh()->status)->toBe(StatementDelivery::STATUS_SENT)
        ->and($delivery->fresh()->share_id)->not->toBeNull();
});

test('statement schedule settings and retry are wired', function () {
    Queue::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = statementOrganization($owner);
    $lease = statementLease($organization, $owner, null, 'S-1');

    $this->actingAs($owner)
        ->put(statementUrl($organization, '/statements/settings'), [
            'auto_send' => true,
            'send_day' => 5,
        ])
        ->assertRedirect();

    expect($organization->fresh()->settings['statement_auto_send'])->toBeTrue()
        ->and($organization->fresh()->settings['statement_send_day'])->toBe(5);

    $delivery = StatementDelivery::create([
        'organization_id' => $organization->id,
        'lease_id' => $lease->id,
        'year' => now()->year,
        'month' => now()->month,
        'status' => StatementDelivery::STATUS_FAILED,
        'error' => 'Gateway rejected.',
        'attempts' => 1,
    ]);

    $this->actingAs($owner)
        ->post(statementUrl($organization, '/statements/deliveries/'.$delivery->id.'/retry'))
        ->assertRedirect();

    Queue::assertPushed(SendTenantStatementJob::class, 1);

    expect($delivery->fresh()->status)->toBe(StatementDelivery::STATUS_QUEUED)
        ->and($delivery->fresh()->error)->toBeNull();
});

test('the scheduled command queues last month on the configured day', function () {
    Queue::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = statementOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    statementLease($organization, $owner, $tenant, 'S-1');

    $organization->settings = [
        ...($organization->settings ?? []),
        'statement_auto_send' => true,
        'statement_send_day' => now()->day,
    ];
    $organization->save();

    $this->artisan('statements:send-scheduled')->assertSuccessful();

    Queue::assertPushed(SendTenantStatementJob::class, 1);

    $previous = now()->subMonthNoOverflow();

    expect(StatementDelivery::query()
        ->where('organization_id', $organization->id)
        ->where('year', $previous->year)
        ->where('month', $previous->month)
        ->exists())->toBeTrue();
});
