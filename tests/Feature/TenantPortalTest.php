<?php

use App\Actions\Billing\SendBillingReminder;
use App\Actions\Deposits\AutoRequestDepositRefund;
use App\Actions\Leases\SendRentReminder;
use App\Actions\Maintenance\UpdateMaintenanceRequest;
use App\Mail\BillingReminderMail;
use App\Mail\RentReminderMail;
use App\Models\AgreementTemplate;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Notification;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\OrganizationMpesaSetting;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\User;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function portalOrganization(User $owner): Organization
{
    return app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Portal Rentals',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
}

function portalProperty(Organization $organization, User $owner, string $name = 'Portal House'): Property
{
    return $organization->properties()->create([
        'name' => $name,
        'slug' => Str::slug($name).'-'.$organization->id,
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
}

function portalLease(
    Organization $organization,
    Property $property,
    User $owner,
    User $tenant,
    string $unitName = 'P-1',
    float $rent = 20000,
    float $deposit = 10000,
): array {
    $person = Person::create([
        'first_name' => 'Portal',
        'last_name' => 'Tenant',
        'email' => $tenant->email,
        'phone' => '+254722111222',
        'status' => 'active',
    ]);
    $tenant->forceFill(['person_id' => $person->id])->save();

    $unit = $property->units()->create([
        'name' => $unitName,
        'status' => 'occupied',
        'rent_amount' => $rent,
        'rent_frequency' => 'monthly',
        'created_by' => $owner->id,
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
        'rent_amount' => $rent,
        'rent_frequency' => 'monthly',
        'deposit' => $deposit,
        'currency' => 'KES',
        'starts_at' => now()->subMonths(2)->toDateString(),
        'status' => 'active',
    ]);

    return [$unit, $lease, $occupant, $person];
}

function portalPayment(Organization $organization, $lease, string $amount = '5000.00', string $reference = 'PORTAL1'): Payment
{
    return Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => $amount,
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'mpesa',
        'reference' => $reference,
        'mpesa_receipt' => $reference,
        'status' => 'received',
        'type' => 'rent',
    ]);
}

test('a tenant sees a balance hero, due date and receipt history', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = portalOrganization($owner);
    $property = portalProperty($organization, $owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    [, $lease] = portalLease($organization, $property, $owner, $tenant);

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

    $payment = portalPayment($organization, $lease);

    $this->actingAs($tenant)
        ->get(route('searcher.rentals'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('searcher/rentals')
            ->has('leases', 1)
            ->where('leases.0.outstanding', '55000.00')
            ->where('leases.0.can_stk', true)
            ->where('leases.0.due_on', fn ($due) => $due !== null)
            ->has('receipts', 1)
            ->where('receipts.0.id', $payment->id)
            ->where('receipts.0.amount', '5000.00')
            ->where('receipts.0.receipt_url', route('searcher.receipts.show', $payment)));
});

test('a tenant can open only their own receipt', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = portalOrganization($owner);
    $property = portalProperty($organization, $owner);

    $tenant = User::factory()->create(['onboarded_at' => now()]);
    [, $lease] = portalLease($organization, $property, $owner, $tenant);
    $payment = portalPayment($organization, $lease);

    $this->actingAs($tenant)
        ->get(route('searcher.receipts.show', $payment))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('organisation/payments/receipt')
            ->where('amount', '5000.00'));

    $otherTenant = User::factory()->create(['onboarded_at' => now()]);
    [, $otherLease] = portalLease($organization, $property, $owner, $otherTenant, 'P-2');
    $otherPayment = portalPayment($organization, $otherLease, '9000.00', 'PORTAL2');

    $this->actingAs($tenant)
        ->get(route('searcher.receipts.show', $otherPayment))
        ->assertRedirect();

    assertErrorToast();
});

test('a swahili tenant sees the portal dictionary', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = portalOrganization($owner);
    $property = portalProperty($organization, $owner);
    $tenant = User::factory()->create(['onboarded_at' => now(), 'locale' => 'sw']);
    portalLease($organization, $property, $owner, $tenant);

    $this->actingAs($tenant)
        ->get(route('searcher.rentals'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('locale', 'sw')
            ->where('translations', fn ($translations) => ($translations['tenant.title'] ?? null) === 'Nyumba zangu za kukodi'));
});

test('a swahili rent reminder uses the tenant language', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = portalOrganization($owner);
    $property = portalProperty($organization, $owner);
    $tenant = User::factory()->create(['onboarded_at' => now(), 'locale' => 'sw']);
    [, $lease] = portalLease($organization, $property, $owner, $tenant);

    app(SendRentReminder::class)->handle($lease, $owner);

    Mail::assertSent(RentReminderMail::class, function (RentReminderMail $mail): bool {
        return str_contains($mail->body, 'Habari')
            && $mail->mailSubject === 'Kikumbusho cha kodi';
    });
});

test('a swahili deposit refund notice uses the tenant language', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = portalOrganization($owner);
    $property = portalProperty($organization, $owner);
    $tenant = User::factory()->create(['onboarded_at' => now(), 'locale' => 'sw']);
    [, $lease] = portalLease($organization, $property, $owner, $tenant);

    app(AutoRequestDepositRefund::class)->handle($organization, $lease, $owner, null, 'move-out');

    $notice = Notification::query()
        ->where('user_id', $tenant->id)
        ->where('event', 'operational_notice')
        ->firstOrFail();

    expect($notice->body)->toContain('Marejesho ya amana')
        ->and($notice->body)->toContain('10,000');
});

test('a user can change language from the profile', function () {
    $user = User::factory()->create(['onboarded_at' => now(), 'locale' => 'en']);

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'notification_channel' => 'email',
            'locale' => 'sw',
        ])
        ->assertRedirect();

    expect($user->fresh()->locale)->toBe('sw');
});

test('onboarding stores the chosen language', function () {
    $user = User::factory()->create(['onboarded_at' => null, 'locale' => 'en']);

    $this->actingAs($user)
        ->post(route('onboarding.complete'), [
            'name' => 'New User',
            'phone' => '+254700111222',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
            'locale' => 'sw',
        ])
        ->assertRedirect();

    expect($user->fresh()->locale)->toBe('sw')
        ->and($user->fresh()->isOnboarded())->toBeTrue();
});

test('a tenant sees the agreement with placeholders resolved', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = portalOrganization($owner);
    $property = portalProperty($organization, $owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    [, $lease] = portalLease($organization, $property, $owner, $tenant);

    $template = AgreementTemplate::create([
        'organization_id' => $organization->id,
        'name' => 'Mkataba wa Majaribio',
        'language' => 'sw',
        'body_html' => '<p>{{occupant_name}} rents {{unit_name}} at {{property_name}}.</p>',
        'created_by' => $owner->id,
    ]);
    $lease->update(['agreement_text' => $template->body_html]);

    $this->actingAs($tenant)
        ->get(route('searcher.rentals'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('leases.0.agreement_text', '<p>Portal Tenant rents P-1 at Portal House.</p>'));
});

test('the tenant payments page shows balances, payment details and receipts', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = portalOrganization($owner);
    $property = portalProperty($organization, $owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    [, $lease] = portalLease($organization, $property, $owner, $tenant);
    $payment = portalPayment($organization, $lease);

    $this->actingAs($tenant)
        ->get(route('searcher.payments.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('searcher/payments')
            ->has('leases', 1)
            ->where('leases.0.unit_name', 'P-1')
            ->where('leases.0.outstanding', '55000.00')
            ->has('receipts', 1)
            ->where('receipts.0.id', $payment->id)
            ->where('receipts.0.receipt_url', route('searcher.receipts.show', $payment)));
});

test('a swahili move-out submission confirms to the tenant in swahili', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = portalOrganization($owner);
    $property = portalProperty($organization, $owner);
    $tenant = User::factory()->create(['onboarded_at' => now(), 'locale' => 'sw']);
    [, $lease] = portalLease($organization, $property, $owner, $tenant);

    $this->actingAs($tenant)
        ->post(route('searcher.move-out-notices.store'), [
            'lease_id' => $lease->id,
            'move_out_date' => now()->addDays(31)->toDateString(),
            'note' => 'Nahamia Mombasa.',
        ])
        ->assertRedirect();

    $notice = Notification::query()
        ->where('user_id', $tenant->id)
        ->where('event', 'operational_notice')
        ->firstOrFail();

    expect($notice->body)->toContain('taarifa yako ya kuhamisha')
        ->and($notice->subject)->toContain('Taarifa ya kuhamisha');
});

test('a swahili maintenance status update notifies the tenant', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = portalOrganization($owner);
    $property = portalProperty($organization, $owner);
    $tenant = User::factory()->create(['onboarded_at' => now(), 'locale' => 'sw']);
    [$unit, $lease, $occupant] = portalLease($organization, $property, $owner, $tenant);

    $request = MaintenanceRequest::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'lease_id' => $lease->id,
        'occupant_id' => $occupant->id,
        'raised_by' => $tenant->id,
        'title' => 'Leaking tap',
        'description' => 'Kitchen tap drips.',
        'status' => 'opened',
        'priority' => 'medium',
        'created_by' => $tenant->id,
    ]);

    app(UpdateMaintenanceRequest::class)->handle($request, $owner, [
        'status' => 'in_progress',
    ]);

    $notice = Notification::query()
        ->where('user_id', $tenant->id)
        ->where('event', 'operational_notice')
        ->firstOrFail();

    expect($notice->body)->toContain('linaendelea');
});

test('a swahili billing reminder uses the owner language', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now(), 'locale' => 'sw']);
    $organization = portalOrganization($owner);
    $plan = Plan::where('price', '>', 0)->firstOrFail();

    $organization->forceFill([
        'plan_id' => $plan->id,
        'trial_ends_at' => now()->addDay(),
    ])->save();

    app(SendBillingReminder::class)->handle($organization->fresh());

    Mail::assertSent(BillingReminderMail::class, function (BillingReminderMail $mail) use ($organization): bool {
        return str_contains($mail->body, 'Kipindi chako cha bure')
            && $mail->mailSubject === 'Kikumbusho cha malipo kwa '.$organization->name;
    });
});

test('a tenant can edit their profile inside the tenant shell', function () {
    $tenant = User::factory()->create([
        'onboarded_at' => now(),
        'locale' => 'en',
        'phone' => '+254700000123',
    ]);

    $this->actingAs($tenant)
        ->get(route('searcher.profile.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('searcher/profile'));

    $this->actingAs($tenant)
        ->patch(route('searcher.profile.update'), [
            'name' => 'Updated Tenant',
            'email' => 'updated-tenant@example.com',
            'phone' => '+254711000456',
            'notification_channel' => 'sms',
            'locale' => 'sw',
        ])
        ->assertRedirect();

    $tenant->refresh();

    expect($tenant->name)->toBe('Updated Tenant')
        ->and($tenant->email)->toBe('updated-tenant@example.com')
        ->and($tenant->phone)->toBe('+254711000456')
        ->and($tenant->notification_channel)->toBe('sms')
        ->and($tenant->locale)->toBe('sw');
});

test('a swahili owner reads the move-out notice in swahili', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now(), 'locale' => 'sw']);
    $organization = portalOrganization($owner);
    $property = portalProperty($organization, $owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    [, $lease] = portalLease($organization, $property, $owner, $tenant);

    $this->actingAs($tenant)
        ->post(route('searcher.move-out-notices.store'), [
            'lease_id' => $lease->id,
            'move_out_date' => now()->addDays(31)->toDateString(),
        ])
        ->assertRedirect();

    $notice = Notification::query()
        ->where('user_id', $owner->id)
        ->where('event', 'operational_notice')
        ->firstOrFail();

    expect($notice->subject)->toContain('Taarifa ya kuhamisha');
});

test('tenant receipt history paginates beyond twenty', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = portalOrganization($owner);
    $property = portalProperty($organization, $owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    [, $lease] = portalLease($organization, $property, $owner, $tenant);

    for ($index = 1; $index <= 25; $index++) {
        portalPayment($organization, $lease, '1000.00', 'REC-'.$index);
    }

    $this->actingAs($tenant)
        ->get(route('searcher.rentals'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('receipts', 20)
            ->where('receipt_pagination.current_page', 1)
            ->where('receipt_pagination.last_page', 2)
            ->where('receipt_pagination.total', 25));

    $this->actingAs($tenant)
        ->get(route('searcher.rentals', ['receipt_page' => 2]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('receipts', 5)
            ->where('receipt_pagination.current_page', 2));

    $this->actingAs($tenant)
        ->get(route('searcher.payments.index', ['receipt_page' => 2]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('receipts', 5)
            ->where('receipt_pagination.total', 25));
});
