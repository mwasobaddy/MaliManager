<?php

use App\Actions\Statements\QueueCombinedOwnerStatements;
use App\Actions\Statements\QueueOwnerStatements;
use App\Actions\Statements\RetryOwnerStatementDelivery;
use App\Jobs\SendCombinedOwnerStatementJob;
use App\Jobs\SendOwnerStatementJob;
use App\Mail\OwnerStatementMail;
use App\Models\Organization;
use App\Models\OwnerStatementDelivery;
use App\Models\Plan;
use App\Models\Property;
use App\Models\User;
use App\Services\CombinedOwnerStatementService;
use App\Services\NotificationService;
use App\Services\OwnerRecipientService;
use App\Services\OwnerStatementPdfStore;
use App\Services\OwnerStatementService;
use App\Services\OwnerStatementTermsService;
use App\Services\SmsClient;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

/**
 * @return array{0: Organization, 1: Property, 2: User}
 */
function ownerDeliverySetup(string $ownerEmail = 'owner@example.com'): array
{
    $owner = User::factory()->create([
        'onboarded_at' => now(),
        'email' => $ownerEmail,
    ]);

    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Delivery Rentals',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => 'simple',
        'currency' => 'KES',
    ]);
    $organization->save();

    $property = $organization->properties()->create([
        'name' => 'Delivery House',
        'slug' => Str::slug('Delivery House').'-'.$organization->id,
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    return [$organization, $property, $owner];
}

function ownerDeliveryUrl(Organization $organization, string $path): string
{
    return 'http://'.$organization->tenant->domains()->value('domain').$path;
}

test('queueing creates one delivery per property and dispatches the job', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $result = app(QueueOwnerStatements::class)->handle($organization, 2026, 1);

    expect($result)->toBe(['queued' => 1, 'skipped' => 0]);

    $delivery = OwnerStatementDelivery::query()->firstOrFail();

    expect($delivery->property_id)->toBe($property->id)
        ->and($delivery->status)->toBe(OwnerStatementDelivery::STATUS_QUEUED)
        ->and($delivery->channel)->toBe('email')
        ->and($delivery->address)->toBe($owner->email);

    Queue::assertPushed(SendOwnerStatementJob::class, 1);
});

test('the job mails the owner, records a notification and marks the delivery sent', function () {
    Mail::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    app(QueueOwnerStatements::class)->handle($organization, 2026, 1);

    $delivery = OwnerStatementDelivery::query()->firstOrFail();

    (new SendOwnerStatementJob($delivery->id))->handle(
        app(OwnerStatementService::class),
        app(OwnerStatementPdfStore::class),
        app(NotificationService::class),
    );

    Mail::assertSent(OwnerStatementMail::class, fn (OwnerStatementMail $mail): bool => $mail->hasTo($owner->email));

    $delivery = $delivery->fresh();

    expect($delivery->status)->toBe(OwnerStatementDelivery::STATUS_SENT)
        ->and($delivery->share_id)->not->toBeNull()
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->sent_at)->not->toBeNull();

    $this->assertDatabaseHas('notifications', [
        'organization_id' => $organization->id,
        'user_id' => $owner->id,
        'event' => 'owner_statement',
        'status' => 'sent',
    ]);
});

test('the owner can send from the page and retry a failed delivery', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $this->actingAs($owner)
        ->post(ownerDeliveryUrl($organization, '/owner-statements/send'), [
            'year' => 2026,
            'month' => 1,
        ])
        ->assertRedirect();

    $delivery = OwnerStatementDelivery::query()->firstOrFail();
    Queue::assertPushed(SendOwnerStatementJob::class, 1);

    $delivery->forceFill([
        'status' => OwnerStatementDelivery::STATUS_FAILED,
        'error' => 'SMTP rejected.',
    ])->save();

    $this->actingAs($owner)
        ->post(ownerDeliveryUrl($organization, '/owner-statements/deliveries/'.$delivery->id.'/retry'))
        ->assertRedirect();

    expect($delivery->fresh()->status)->toBe(OwnerStatementDelivery::STATUS_QUEUED)
        ->and($delivery->fresh()->error)->toBeNull();
});

test('the scheduled command queues the previous month on the configured day', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $organization->settings = [
        ...($organization->settings ?? []),
        'owner_statement_auto_send' => true,
        'owner_statement_send_day' => now()->day,
    ];
    $organization->save();

    $this->artisan('statements:send-owner-scheduled')->assertSuccessful();

    $previous = now()->subMonthNoOverflow();

    expect(OwnerStatementDelivery::query()
        ->where('organization_id', $organization->id)
        ->where('year', $previous->year)
        ->where('month', $previous->month)
        ->exists())->toBeTrue();

    Queue::assertPushed(SendOwnerStatementJob::class, 1);
});

test('a property can name its own email and sms recipients', function () {
    Queue::fake();
    Mail::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $property->forceFill([
        'settings' => [
            OwnerRecipientService::SETTINGS_KEY => ['billing@example.com', '+254722000111'],
        ],
    ])->save();

    $result = app(QueueOwnerStatements::class)->handle($organization, 2026, 1);

    expect($result)->toBe(['queued' => 2, 'skipped' => 0]);

    $deliveries = OwnerStatementDelivery::query()->orderBy('id')->get();

    expect($deliveries)->toHaveCount(2)
        ->and($deliveries[0]->channel)->toBe('email')
        ->and($deliveries[0]->address)->toBe('billing@example.com')
        ->and($deliveries[1]->channel)->toBe('sms')
        ->and($deliveries[1]->address)->toBe('+254722000111');
});

test('the sms recipient receives a link and each recipient retries on its own', function () {
    Queue::fake();

    $fake = new class extends SmsClient
    {
        /** @var list<array{to: string, message: string}> */
        public array $sent = [];

        public function send(string $to, string $message): array
        {
            $this->sent[] = ['to' => $to, 'message' => $message];

            return ['status' => 'success', 'data' => []];
        }

        public function succeeded(array $result): bool
        {
            return true;
        }
    };

    app()->instance(SmsClient::class, $fake);

    [$organization, $property, $owner] = ownerDeliverySetup();

    $property->forceFill([
        'settings' => [
            OwnerRecipientService::SETTINGS_KEY => ['billing@example.com', '+254722000111'],
        ],
    ])->save();

    app(QueueOwnerStatements::class)->handle($organization, 2026, 1);

    $sms = OwnerStatementDelivery::query()->where('channel', 'sms')->firstOrFail();
    $email = OwnerStatementDelivery::query()->where('channel', 'email')->firstOrFail();

    (new SendOwnerStatementJob($sms->id))->handle(
        app(OwnerStatementService::class),
        app(OwnerStatementPdfStore::class),
        app(NotificationService::class),
    );

    expect($fake->sent)->toHaveCount(1)
        ->and($fake->sent[0]['to'])->toBe('+254722000111')
        ->and($fake->sent[0]['message'])->toContain('/share/')
        ->and($sms->fresh()->status)->toBe(OwnerStatementDelivery::STATUS_SENT)
        ->and($email->fresh()->status)->toBe(OwnerStatementDelivery::STATUS_QUEUED);

    $sms->fresh()->forceFill(['status' => OwnerStatementDelivery::STATUS_FAILED, 'error' => 'No route.'])->save();

    app(RetryOwnerStatementDelivery::class)->handle($sms->fresh(), $organization);

    expect($sms->fresh()->status)->toBe(OwnerStatementDelivery::STATUS_QUEUED)
        ->and($email->fresh()->status)->toBe(OwnerStatementDelivery::STATUS_QUEUED);
});

test('recipients can be saved per property and fall back to the owner', function () {
    [$organization, $property, $owner] = ownerDeliverySetup();

    $this->actingAs($owner)
        ->put(ownerDeliveryUrl($organization, '/owner-statements/recipients'), [
            'property_id' => $property->id,
            'recipients' => "billing@example.com\n+254 722 000 111",
        ])
        ->assertRedirect();

    expect($property->fresh()->settings[OwnerRecipientService::SETTINGS_KEY])
        ->toBe(['billing@example.com', '+254 722 000 111']);

    $this->actingAs($owner)
        ->put(ownerDeliveryUrl($organization, '/owner-statements/recipients'), [
            'property_id' => $property->id,
            'recipients' => '',
        ])
        ->assertRedirect();

    $resolved = app(OwnerRecipientService::class)->forProperty($organization, $property->fresh());

    expect($resolved)->toBe([['channel' => 'email', 'address' => $owner->email]]);
});

test('an invalid recipient line is rejected', function () {
    [$organization, $property, $owner] = ownerDeliverySetup();

    $this->actingAs($owner)
        ->put(ownerDeliveryUrl($organization, '/owner-statements/recipients'), [
            'property_id' => $property->id,
            'recipients' => 'not-an-email',
        ])
        ->assertSessionHasErrors('recipients');

    expect($property->fresh()->settings[OwnerRecipientService::SETTINGS_KEY] ?? null)->toBeNull();
});

test('one owner pdf is reused across recipients and sends', function () {
    Storage::fake('local');

    [$organization, $property, $owner] = ownerDeliverySetup();

    $store = app(OwnerStatementPdfStore::class);
    $first = $store->path($organization, $property, 2026, 1);

    Storage::disk('local')->put($first, 'cached-pdf');

    $second = $store->path($organization, $property, 2026, 1);

    expect($second)->toBe($first)
        ->and(Storage::disk('local')->get($second))->toBe('cached-pdf');
});

test('re-sending keeps delivery history under a new run', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    app(QueueOwnerStatements::class)->handle($organization, 2026, 1);
    app(QueueOwnerStatements::class)->handle($organization, 2026, 1);

    $deliveries = OwnerStatementDelivery::query()->orderBy('id')->get();

    expect($deliveries)->toHaveCount(2)
        ->and($deliveries[0]->run_id)->not->toBeNull()
        ->and($deliveries[0]->run_id)->not->toBe($deliveries[1]->run_id);

    $this->actingAs($owner)
        ->get(ownerDeliveryUrl($organization, '/owner-statements?year=2026&month=1'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('delivery_runs', 2));

    $deliveries[0]->forceFill([
        'status' => OwnerStatementDelivery::STATUS_FAILED,
        'error' => 'SMTP rejected.',
    ])->save();

    $this->actingAs($owner)
        ->post(ownerDeliveryUrl($organization, '/owner-statements/runs/'.$deliveries[0]->run_id.'/resend'), [
            'year' => 2026,
            'month' => 1,
        ])
        ->assertRedirect();

    expect($deliveries[0]->fresh()->status)->toBe(OwnerStatementDelivery::STATUS_QUEUED)
        ->and($deliveries[1]->fresh()->status)->toBe(OwnerStatementDelivery::STATUS_QUEUED);
});

test('a phone delivery exposes a whatsapp forwarding link', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $property->forceFill([
        'settings' => [
            OwnerRecipientService::SETTINGS_KEY => ['+254722000111'],
        ],
    ])->save();

    app(QueueOwnerStatements::class)->handle($organization, 2026, 1);

    $this->actingAs($owner)
        ->get(ownerDeliveryUrl($organization, '/owner-statements?year=2026&month=1'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('deliveries.0.channel', 'sms')
            ->where('deliveries.0.address', '+254722000111')
            ->where('deliveries.0.whatsapp_url', fn ($url) => str_contains($url, 'https://wa.me/254722000111')));
});

test('the combined statement can be emailed to owners with its own run', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $this->actingAs($owner)
        ->post(ownerDeliveryUrl($organization, '/owner-statements/combined/send'), [
            'year' => 2026,
            'month' => 1,
        ])
        ->assertRedirect();

    $delivery = OwnerStatementDelivery::query()->firstOrFail();

    expect($delivery->kind)->toBe('combined')
        ->and($delivery->property_id)->toBeNull()
        ->and($delivery->channel)->toBe('email')
        ->and($delivery->address)->toBe($owner->email)
        ->and($delivery->status)->toBe(OwnerStatementDelivery::STATUS_QUEUED);

    Queue::assertPushed(SendCombinedOwnerStatementJob::class, 1);

    Mail::fake();

    (new SendCombinedOwnerStatementJob($delivery->id))->handle(
        app(CombinedOwnerStatementService::class),
        app(OwnerStatementPdfStore::class),
        app(NotificationService::class),
    );

    Mail::assertSent(OwnerStatementMail::class, fn (OwnerStatementMail $mail): bool => $mail->hasTo($owner->email));

    expect($delivery->fresh()->status)->toBe(OwnerStatementDelivery::STATUS_SENT)
        ->and($delivery->fresh()->share_id)->not->toBeNull();
});

test('the combined pdf is cached like a property pdf', function () {
    Storage::fake('local');

    [$organization, $property, $owner] = ownerDeliverySetup();

    $store = app(OwnerStatementPdfStore::class);
    $first = $store->combinedPath($organization, 2026, 1);

    Storage::disk('local')->put($first, 'cached-combined');

    $second = $store->combinedPath($organization, 2026, 1);

    expect($second)->toBe($first)
        ->and(Storage::disk('local')->get($second))->toBe('cached-combined');
});

test('the combined statement can also go by sms', function () {
    Queue::fake();

    $fake = new class extends SmsClient
    {
        /** @var list<array{to: string, message: string}> */
        public array $sent = [];

        public function send(string $to, string $message): array
        {
            $this->sent[] = ['to' => $to, 'message' => $message];

            return ['status' => 'success', 'data' => []];
        }

        public function succeeded(array $result): bool
        {
            return true;
        }
    };

    app()->instance(SmsClient::class, $fake);

    [$organization, $property, $owner] = ownerDeliverySetup();
    $owner->forceFill(['phone' => '+254733000111'])->save();

    app(QueueCombinedOwnerStatements::class)->handle($organization, 2026, 1);

    $sms = OwnerStatementDelivery::query()
        ->where('kind', 'combined')
        ->where('channel', 'sms')
        ->firstOrFail();

    (new SendCombinedOwnerStatementJob($sms->id))->handle(
        app(CombinedOwnerStatementService::class),
        app(OwnerStatementPdfStore::class),
        app(NotificationService::class),
    );

    expect($fake->sent)->toHaveCount(1)
        ->and($fake->sent[0]['to'])->toBe('+254733000111')
        ->and($fake->sent[0]['message'])->toContain('/share/')
        ->and($sms->fresh()->status)->toBe(OwnerStatementDelivery::STATUS_SENT);
});

test('the combined schedule queues the previous month', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $organization->settings = [
        ...($organization->settings ?? []),
        'owner_combined_auto_send' => true,
        'owner_combined_send_day' => now()->day,
    ];
    $organization->save();

    $this->artisan('statements:send-owner-combined-scheduled')->assertSuccessful();

    $previous = now()->subMonthNoOverflow();

    expect(OwnerStatementDelivery::query()
        ->where('organization_id', $organization->id)
        ->where('kind', 'combined')
        ->where('year', $previous->year)
        ->where('month', $previous->month)
        ->exists())->toBeTrue();

    Queue::assertPushed(SendCombinedOwnerStatementJob::class, 1);
});

test('the combined schedule catches up after its send day', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $organization->settings = [
        ...($organization->settings ?? []),
        'owner_combined_auto_send' => true,
        'owner_combined_send_day' => max(1, now()->day - 1),
    ];
    $organization->save();

    $this->artisan('statements:send-owner-combined-scheduled')->assertSuccessful();

    $previous = now()->subMonthNoOverflow();

    expect(OwnerStatementDelivery::query()
        ->where('organization_id', $organization->id)
        ->where('kind', 'combined')
        ->where('year', $previous->year)
        ->where('month', $previous->month)
        ->exists())->toBeTrue();
});

test('fee rules can be saved as a history', function () {
    [$organization, $property, $owner] = ownerDeliverySetup();

    $this->actingAs($owner)
        ->put(ownerDeliveryUrl($organization, '/owner-statements/fee-rules'), [
            'property_id' => $property->id,
            'rules' => [
                ['from' => '2026-02-01', 'until' => null, 'percent' => '5', 'fixed' => '0', 'vat_percent' => '0', 'minimum' => '0'],
                ['from' => '2026-01-01', 'until' => '2026-01-31', 'percent' => '10', 'fixed' => '0', 'vat_percent' => '16', 'minimum' => '500'],
            ],
        ])
        ->assertRedirect();

    $rules = $property->fresh()->settings[OwnerStatementTermsService::RULES_KEY];

    expect($rules)->toHaveCount(2)
        ->and($rules[0]['from'])->toBe('2026-01-01')
        ->and($rules[0]['vat_percent'])->toBe('16.00')
        ->and($rules[1]['from'])->toBe('2026-02-01')
        ->and($rules[1]['percent'])->toBe('5.00');
});

test('combined scheduling catches up multiple missed months', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $last = now()->subMonthsNoOverflow(3);

    OwnerStatementDelivery::create([
        'organization_id' => $organization->id,
        'kind' => 'combined',
        'property_id' => null,
        'year' => $last->year,
        'month' => $last->month,
        'run_id' => 'legacy',
        'channel' => 'email',
        'address' => $owner->email,
        'status' => OwnerStatementDelivery::STATUS_SENT,
        'sent_at' => $last,
    ]);

    $organization->settings = [
        ...($organization->settings ?? []),
        'owner_combined_auto_send' => true,
        'owner_combined_send_day' => 1,
    ];
    $organization->save();

    $this->artisan('statements:send-owner-combined-scheduled')->assertSuccessful();

    foreach ([2, 1] as $monthsAgo) {
        $period = now()->subMonthsNoOverflow($monthsAgo);

        expect(OwnerStatementDelivery::query()
            ->where('organization_id', $organization->id)
            ->where('kind', 'combined')
            ->where('year', $period->year)
            ->where('month', $period->month)
            ->exists())->toBeTrue();
    }
});

test('property owner sends catch up multiple missed months', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $last = now()->subMonthsNoOverflow(3);

    OwnerStatementDelivery::create([
        'organization_id' => $organization->id,
        'kind' => 'property',
        'property_id' => $property->id,
        'year' => $last->year,
        'month' => $last->month,
        'run_id' => 'legacy',
        'channel' => 'email',
        'address' => $owner->email,
        'status' => OwnerStatementDelivery::STATUS_SENT,
        'sent_at' => $last,
    ]);

    $organization->settings = [
        ...($organization->settings ?? []),
        'owner_statement_auto_send' => true,
        'owner_statement_send_day' => 1,
    ];
    $organization->save();

    $this->artisan('statements:send-owner-scheduled')->assertSuccessful();

    foreach ([2, 1] as $monthsAgo) {
        $period = now()->subMonthsNoOverflow($monthsAgo);

        expect(OwnerStatementDelivery::query()
            ->where('organization_id', $organization->id)
            ->where('kind', 'property')
            ->where('property_id', $property->id)
            ->where('year', $period->year)
            ->where('month', $period->month)
            ->exists())->toBeTrue();
    }
});

test('combined catch-up supports a dry run', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $last = now()->subMonthsNoOverflow(3);

    OwnerStatementDelivery::create([
        'organization_id' => $organization->id,
        'kind' => 'combined',
        'property_id' => null,
        'year' => $last->year,
        'month' => $last->month,
        'run_id' => 'legacy',
        'channel' => 'email',
        'address' => $owner->email,
        'status' => OwnerStatementDelivery::STATUS_SENT,
        'sent_at' => $last,
    ]);

    $organization->settings = [
        ...($organization->settings ?? []),
        'owner_combined_auto_send' => true,
        'owner_combined_send_day' => 1,
    ];
    $organization->save();

    $this->artisan('statements:send-owner-combined-scheduled', ['--dry-run' => true])
        ->assertSuccessful();

    $twoMonthsAgo = now()->subMonthsNoOverflow(2);

    expect(OwnerStatementDelivery::query()
        ->where('organization_id', $organization->id)
        ->where('kind', 'combined')
        ->where('year', $twoMonthsAgo->year)
        ->where('month', $twoMonthsAgo->month)
        ->exists())->toBeFalse();

    Queue::assertNothingPushed();
});

test('the catch-up preview lists months without queueing', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $last = now()->subMonthsNoOverflow(3);

    foreach ([['property', $property->id], ['combined', null]] as [$kind, $propertyId]) {
        OwnerStatementDelivery::create([
            'organization_id' => $organization->id,
            'kind' => $kind,
            'property_id' => $propertyId,
            'year' => $last->year,
            'month' => $last->month,
            'run_id' => 'legacy',
            'channel' => 'email',
            'address' => $owner->email,
            'status' => OwnerStatementDelivery::STATUS_SENT,
            'sent_at' => $last,
        ]);
    }

    $this->actingAs($owner)
        ->get(ownerDeliveryUrl($organization, '/owner-statements/catchup-preview'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/owner-catchup-preview')
            ->has('property_plan', 1)
            ->has('property_plan.0.months', 2)
            ->has('combined_months', 2));

    Queue::assertNothingPushed();
});

test('the catch-up preview can queue the listed months', function () {
    Queue::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    $last = now()->subMonthsNoOverflow(3);

    OwnerStatementDelivery::create([
        'organization_id' => $organization->id,
        'kind' => 'combined',
        'property_id' => null,
        'year' => $last->year,
        'month' => $last->month,
        'run_id' => 'legacy',
        'channel' => 'email',
        'address' => $owner->email,
        'status' => OwnerStatementDelivery::STATUS_SENT,
        'sent_at' => $last,
    ]);

    $this->actingAs($owner)
        ->post(ownerDeliveryUrl($organization, '/owner-statements/catchup'))
        ->assertRedirect();

    Queue::assertPushed(SendCombinedOwnerStatementJob::class);
    Queue::assertPushed(SendOwnerStatementJob::class);

    $twoMonthsAgo = now()->subMonthsNoOverflow(2);

    expect(OwnerStatementDelivery::query()
        ->where('organization_id', $organization->id)
        ->where('year', $twoMonthsAgo->year)
        ->where('month', $twoMonthsAgo->month)
        ->exists())->toBeTrue();
});
