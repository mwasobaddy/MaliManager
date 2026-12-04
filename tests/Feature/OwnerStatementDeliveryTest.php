<?php

use App\Actions\Statements\QueueOwnerStatements;
use App\Jobs\SendOwnerStatementJob;
use App\Mail\OwnerStatementMail;
use App\Models\Organization;
use App\Models\OwnerStatementDelivery;
use App\Models\Plan;
use App\Models\Property;
use App\Models\User;
use App\Services\OwnerStatementService;
use App\Services\TenantService;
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
        ->and($delivery->recipients)->toBe([$owner->email]);

    Queue::assertPushed(SendOwnerStatementJob::class, 1);
});

test('the job mails the owner, records a notification and marks the delivery sent', function () {
    Mail::fake();

    [$organization, $property, $owner] = ownerDeliverySetup();

    app(QueueOwnerStatements::class)->handle($organization, 2026, 1);

    $delivery = OwnerStatementDelivery::query()->firstOrFail();

    (new SendOwnerStatementJob($delivery->id))->handle(app(OwnerStatementService::class));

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
