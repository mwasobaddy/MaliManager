<?php

use App\Enums\AiFeature;
use App\Jobs\SendRentReminderJob;
use App\Mail\BillingReminderMail;
use App\Models\AiSetting;
use App\Models\AiUsageLog;
use App\Models\Lease;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Person;
use App\Models\Plan;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\SmsClient;
use App\Services\TenantService;
use App\Support\Ai\AiGateway;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function notifyOrg(User $owner): Organization
{
    return app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Notify Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
}

function notifyUrl(Organization $organization, string $path): string
{
    $domain = $organization->tenant->domains()->firstOrCreate([
        'domain' => $organization->slug.'.notify.test',
    ]);

    return "http://{$domain->domain}{$path}";
}

function notifyAdmin(): User
{
    $admin = User::factory()->create(['onboarded_at' => now()]);
    $admin->assignRole('admin');

    return $admin;
}

test('every billing send writes a delivery record', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = notifyOrg($owner);

    app(NotificationService::class)->sendBillingReminder(
        $owner,
        $organization->name,
        'Starter',
        'Your trial ends soon.',
        $organization,
    );

    $record = Notification::query()->where('user_id', $owner->id)->firstOrFail();

    expect($record->event)->toBe('billing_reminder')
        ->and($record->channel)->toBe(Notification::CHANNEL_MAIL)
        ->and($record->status)->toBe(Notification::STATUS_SENT)
        ->and($record->sent_at)->not->toBeNull()
        ->and($record->organization_id)->toBe($organization->id);

    Mail::assertSent(BillingReminderMail::class);
});

test('a failed sms send writes a failed delivery and stays retryable from the dashboard', function () {
    Mail::fake();

    $failing = new class extends SmsClient
    {
        public function __construct() {}

        public function send(string $to, string $message): array
        {
            return ['ok' => false, 'to' => $to];
        }
    };
    app()->instance(SmsClient::class, $failing);

    $owner = User::factory()->create(['onboarded_at' => now(), 'phone' => '+254700000001']);
    $owner->notification_channel = 'sms';
    $owner->save();
    $organization = notifyOrg($owner);

    $service = app(NotificationService::class);
    $sent = $service->sendBillingReminder($owner, $organization->name, 'Starter', 'Trial ending.', $organization);

    expect($sent)->toBeTrue();

    $smsRow = Notification::query()
        ->where('user_id', $owner->id)
        ->where('channel', Notification::CHANNEL_SMS)
        ->firstOrFail();

    expect($smsRow->status)->toBe(Notification::STATUS_FAILED)
        ->and($smsRow->error)->not->toBeNull();

    // The mail fallback still went out and was logged as sent.
    expect(Notification::query()->where('channel', Notification::CHANNEL_MAIL)->where('status', Notification::STATUS_SENT)->count())->toBe(1);

    // A failed job is retryable by a platform admin.
    $uuid = (string) Str::uuid();
    DB::table('failed_jobs')->insert([
        'uuid' => $uuid,
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['uuid' => $uuid, 'displayName' => 'probe']),
        'exception' => 'probe failure',
        'failed_at' => now()->toDateTimeString(),
    ]);

    $this->actingAs(notifyAdmin())
        ->post("https://malimanager.test/platform/failed-jobs/{$uuid}/retry")
        ->assertRedirect();

    expect(DB::table('failed_jobs')->where('uuid', $uuid)->count())->toBe(0);
});

test('per-event channel preference routes the send', function () {
    Mail::fake();

    $failing = new class extends SmsClient
    {
        public function __construct() {}

        public function send(string $to, string $message): array
        {
            return ['ok' => false, 'to' => $to];
        }
    };
    app()->instance(SmsClient::class, $failing);

    $owner = User::factory()->create(['onboarded_at' => now(), 'phone' => '+254700000002']);
    $owner->notification_channel = 'sms';
    $owner->notification_preferences = ['rent_reminder' => 'mail'];
    $owner->save();
    $organization = notifyOrg($owner);

    // Preference says mail: no SMS attempt, straight to email.
    app(NotificationService::class)->sendRentReminder($owner, 'Please pay.', null, []);

    expect(Notification::query()->where('channel', Notification::CHANNEL_SMS)->count())->toBe(0);
    expect(Notification::query()->where('channel', Notification::CHANNEL_MAIL)->where('status', Notification::STATUS_SENT)->count())->toBe(1);

    // Without the override the sms channel (and its failure row) applies.
    $owner->forceFill(['notification_preferences' => null])->save();

    app(NotificationService::class)->sendRentReminder($owner, 'Please pay again.');

    expect(Notification::query()->where('channel', Notification::CHANNEL_SMS)->where('status', Notification::STATUS_FAILED)->count())->toBe(1);
});

test('notification centre lists deliveries and marks them read', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = notifyOrg($owner);
    $organization->properties()->create([
        'name' => 'Notify Block', 'slug' => 'notify-block', 'status' => 'active', 'created_by' => $owner->id,
    ]);

    app(NotificationService::class)->sendBillingReminder(
        $owner, $organization->name, 'Starter', 'Trial ending.', $organization,
    );

    $this->actingAs($owner)
        ->get(notifyUrl($organization, '/notifications'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('unread_count', 1)
            ->where('notifications.0.event', 'billing_reminder'));

    $record = Notification::query()->where('user_id', $owner->id)->firstOrFail();

    $this->actingAs($owner)
        ->post(notifyUrl($organization, "/notifications/{$record->id}/read"))
        ->assertRedirect();

    expect($record->fresh()->read_at)->not->toBeNull();

    // A delivery for someone else is unreachable.
    $other = User::factory()->create(['onboarded_at' => now()]);

    $this->actingAs($other)
        ->post(notifyUrl($organization, "/notifications/{$record->id}/read"))
        ->assertNotFound();
});

test('ai resolves the capped platform default when the org has no key', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = notifyOrg($owner);

    $gateway = app(AiGateway::class);

    expect($gateway->resolve($owner, AiFeature::AskData, $organization))->toBeNull();

    $setting = new AiSetting([
        'provider' => 'openai',
        'model' => 'gpt-4o-mini',
        'api_key' => 'sk-platform-default-key-for-tests-123',
        'features' => [AiFeature::AskData->value],
        'allow_all_members' => true,
        'monthly_token_limit' => 200000,
    ]);
    $setting->owner_type = 'platform';
    $setting->owner_id = 0;
    $setting->save();

    $credential = $gateway->resolve($owner, AiFeature::AskData, $organization);

    expect($credential)->not->toBeNull()
        ->and($credential->source)->toBe('platform');

    // An exhausted cap stops resolving instead of spending more.
    AiUsageLog::create([
        'organization_id' => $organization->id,
        'user_id' => $owner->id,
        'feature' => AiFeature::AskData->value,
        'provider' => 'openai',
        'model' => 'gpt-4o-mini',
        'prompt_tokens' => 200000,
        'completion_tokens' => 1,
        'status' => 'success',
    ]);

    expect($gateway->resolve($owner, AiFeature::AskData, $organization))->toBeNull();
});

test('owner can cap tokens and allow roles from ai settings', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = notifyOrg($owner);
    $organization->properties()->create([
        'name' => 'Notify Block', 'slug' => 'notify-block', 'status' => 'active', 'created_by' => $owner->id,
    ]);

    $response = $this->actingAs($owner)
        ->from(notifyUrl($organization, '/ai-settings'))
        ->put(notifyUrl($organization, '/ai-settings'), [
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'api_key' => 'sk-org-key-for-cap-test-1234567890',
            'features' => ['ask_data'],
            'allow_all_members' => false,
            'allowed_user_ids' => [],
            'allowed_roles' => ['Manager', ''],
            'monthly_token_limit' => 50000,
        ]);
    $response = $this->actingAs($owner)
        ->from(notifyUrl($organization, '/ai-settings'))
        ->put(notifyUrl($organization, '/ai-settings'), [
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'api_key' => 'sk-org-key-for-cap-test-1234567890',
            'features' => ['ask_data'],
            'allow_all_members' => false,
            'allowed_user_ids' => [],
            'allowed_roles' => ['Manager', ''],
            'monthly_token_limit' => 50000,
        ]);
    $response->assertRedirect();

    $setting = AiSetting::query()->whereMorphedTo('owner', $organization)->firstOrFail();

    expect($setting->monthly_token_limit)->toBe(50000)
        ->and($setting->allowed_roles)->toBe(['manager']);
});

test('notification preferences save per-event channels', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);

    $this->actingAs($owner)
        ->from('https://malimanager.test/settings/notifications')
        ->put('https://malimanager.test/settings/notifications', [
            'preferences' => [
                'rent_reminder' => 'sms',
                'weekly_digest' => 'mail',
                'bogus_event' => 'sms',
            ],
        ])
        ->assertRedirect();

    // Unknown events never persist; unknown channels are rejected by
    // validation before anything saves.
    expect($owner->fresh()->notification_preferences)->toBe([
        'rent_reminder' => 'sms',
        'weekly_digest' => 'mail',
    ]);

    $this->actingAs($owner)
        ->from('https://malimanager.test/settings/notifications')
        ->put('https://malimanager.test/settings/notifications', [
            'preferences' => ['board_pack' => 'carrier-pigeon'],
        ])
        ->assertRedirect();

    expect($owner->fresh()->notification_preferences)->toBe([
        'rent_reminder' => 'sms',
        'weekly_digest' => 'mail',
    ]);
});

test('overdue reminders dispatch one idempotent job per lease per day', function () {
    Queue::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = notifyOrg($owner);
    $property = $organization->properties()->create([
        'name' => 'Notify Block', 'slug' => 'notify-block', 'status' => 'active', 'created_by' => $owner->id,
    ]);

    $unit = $property->units()->create(['name' => 'N1', 'status' => 'occupied', 'created_by' => $owner->id]);
    $person = Person::create(['first_name' => 'N', 'last_name' => 'Tenant']);
    $lease = Lease::create([
        'person_id' => $person->id,
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'starts_at' => '2025-01-01',
        'rent_amount' => '10000.00',
        'rent_frequency' => 'monthly',
        'currency' => 'KES',
        'status' => 'active',
        'overdue_since' => now()->subDays(3)->toDateString(),
    ]);

    $this->artisan('rent:remind-overdue')->assertSuccessful();

    Queue::assertPushed(SendRentReminderJob::class, 1);
    expect((new SendRentReminderJob($lease->id, $owner->id, now()->toDateString()))->uniqueId())
        ->toBe("rent-reminder:{$lease->id}:".now()->toDateString());
});
