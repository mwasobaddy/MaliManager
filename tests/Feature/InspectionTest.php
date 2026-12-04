<?php

use App\Enums\AiFeature;
use App\Jobs\SendInspectionReportJob;
use App\Mail\InspectionReportMail;
use App\Models\AiSetting;
use App\Models\AiUsageLog;
use App\Models\Inspection;
use App\Models\InspectionReportDelivery;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\User;
use App\Services\DocumentSharing;
use App\Services\InspectionReportPdfStore;
use App\Services\InspectionReportService;
use App\Services\NotificationService;
use App\Services\TenantService;
use App\Support\StorageLayout;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Prism\Prism\ValueObjects\Usage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Facade::clearResolvedInstance('prism');
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function inspectionOrg(User $owner): Organization
{
    return app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Acme Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
}

function inspectionProperty(Organization $organization, User $owner): Property
{
    return $organization->properties()->create([
        'name' => 'Sunset Heights',
        'slug' => 'sunset-heights',
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
}

function inspectionUrl(Organization $organization, string $path): string
{
    $domain = $organization->tenant->domains()->firstOrCreate([
        'domain' => $organization->slug.'.inspect.test',
    ]);

    return "http://{$domain->domain}{$path}";
}

test('owners create an inspection with photos stored in the tenant layout', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = inspectionOrg($owner);
    $property = inspectionProperty($organization, $owner);
    $unit = $property->units()->create(['name' => 'A1', 'created_by' => $owner->id]);

    $photos = [
        File::fake()->image('kitchen.png'),
        File::fake()->image('bathroom.jpg'),
    ];

    $this->actingAs($owner)
        ->post(inspectionUrl($organization, '/sunset-heights/inspections'), [
            'title' => 'Move-out walkthrough',
            'unit_id' => $unit->id,
            'inspection_date' => '2026-08-26',
            'notes' => 'Small scuff on living room wall.',
            'photos' => $photos,
        ])->assertRedirect();

    $inspection = Inspection::first();

    expect($inspection)->not->toBeNull()
        ->and($inspection->unit_id)->toBe($unit->id)
        ->and($inspection->getMedia('photos'))->toHaveCount(2)
        ->and($inspection->getMedia('photos')->first()->getPathRelativeToRoot())
        ->toStartWith('acme-estates/sunset-heights/inspections/');
});

test('generate report stores the structured AI analysis and logs usage', function () {
    Queue::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = inspectionOrg($owner);
    $property = inspectionProperty($organization, $owner);
    $unit = $property->units()->create(['name' => 'A1', 'created_by' => $owner->id]);

    AiSetting::create([
        'owner_type' => $organization->getMorphClass(),
        'owner_id' => $organization->id,
        'provider' => 'openai',
        'model' => 'gpt-4o',
        'api_key' => 'sk-inspect-key-1234567890',
        'features' => [AiFeature::InspectionReports->value],
        'allow_all_members' => true,
    ]);

    Inspection::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'title' => 'Move-out walkthrough',
        'inspection_date' => '2026-08-26',
        'notes' => 'Scuff on wall.',
        'created_by' => $owner->id,
    ]);

    $inspection = Inspection::first();
    $inspection->addMedia(File::fake()->image('living-room.png'))->toMediaCollection('photos');

    Prism::fake([
        StructuredResponseFake::make()
            ->withStructured([
                'overall_condition' => 'good',
                'areas' => [
                    ['area' => 'Living room', 'condition' => 'good', 'issues' => 'Minor scuff on wall'],
                ],
                'recommendations' => ['Repaint scuffed wall before re-listing'],
            ])
            ->withUsage(new Usage(400, 200)),
    ]);

    $this->actingAs($owner)
        ->post(inspectionUrl($organization, "/sunset-heights/inspections/{$inspection->id}/report"))
        ->assertRedirect();

    fwrite(STDERR, 'FLASH: '.json_encode(session('inertia.flash_data')).PHP_EOL);

    $inspection->refresh();

    expect($inspection->ai_report['overall_condition'])->toBe('good')
        ->and($inspection->ai_report['areas'][0]['issues'])->toContain('scuff')
        ->and($inspection->report_generated_at)->not->toBeNull()
        ->and(AiUsageLog::where('feature', 'inspection_reports')->count())->toBe(1);
});

test('staff without inspection.manage cannot create inspections', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = inspectionOrg($owner);
    inspectionProperty($organization, $owner);

    $staff = User::factory()->create(['onboarded_at' => now()]);
    $organization->users()->attach($staff->id, ['is_owner' => false, 'status' => 'active']);

    // Global handler converts 403 into redirect + toast.
    $this->actingAs($staff)
        ->post(inspectionUrl($organization, '/sunset-heights/inspections'), [
            'title' => 'Nope',
            'unit_id' => 1,
            'inspection_date' => '2026-08-26',
        ])->assertRedirect();

    expect(Inspection::count())->toBe(0);
});

test('inspection show page exposes the property slug for its route actions', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = inspectionOrg($owner);
    $property = inspectionProperty($organization, $owner);

    $unit = $property->units()->create([
        'name' => 'A1',
        'status' => 'occupied',
        'created_by' => $owner->id,
    ]);

    $inspection = Inspection::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'title' => 'Move-in check',
        'inspection_date' => now()->toDateString(),
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->get(inspectionUrl($organization, "/sunset-heights/inspections/{$inspection->id}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('organisation/inspections/show')
            ->where('propertySlug', 'sunset-heights'));
});

test('deleting an inspection needs no password', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = inspectionOrg($owner);
    $property = inspectionProperty($organization, $owner);

    $unit = $property->units()->create([
        'name' => 'A1',
        'status' => 'occupied',
        'created_by' => $owner->id,
    ]);

    $inspection = Inspection::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'title' => 'Move-in check',
        'inspection_date' => now()->toDateString(),
        'created_by' => $owner->id,
    ]);

    // Archiving is reversible from the trash, so no password is asked.
    $this->actingAs($owner)
        ->delete(inspectionUrl($organization, "/sunset-heights/inspections/{$inspection->id}"))
        ->assertRedirect();

    expect(Inspection::find($inspection->id))->toBeNull()
        ->and(Inspection::withTrashed()->find($inspection->id))->not->toBeNull();
});

test('inspection pages and report pdf use the property letterhead', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = inspectionOrg($owner);
    $property = inspectionProperty($organization, $owner);
    $unit = $property->units()->create(['name' => 'A1', 'created_by' => $owner->id]);

    $organization->settings = [
        ...($organization->settings ?? []),
        'statement_brand' => [
            'display_name' => 'Sunset Lettings',
            'phone' => '+254700222333',
            'footer' => 'Inspections by Sunset Lettings.',
        ],
    ];
    $organization->save();

    $inspection = Inspection::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'title' => 'Move-out walkthrough',
        'inspection_date' => '2026-01-10',
        'notes' => 'Kitchen needs paint.',
        'ai_report' => [
            'overall_condition' => 'fair',
            'areas' => [
                ['area' => 'Kitchen', 'condition' => 'fair', 'issues' => 'Peeling paint'],
            ],
            'recommendations' => ['Repaint the kitchen'],
        ],
        'report_generated_at' => now(),
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->get(inspectionUrl($organization, '/sunset-heights/inspections/'.$inspection->id))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('organisation/inspections/show')
            ->where('branding.display_name', 'Sunset Lettings')
            ->where('branding.footer', 'Inspections by Sunset Lettings.'));

    $this->actingAs($owner)
        ->get(inspectionUrl($organization, '/sunset-heights/inspections/'.$inspection->id.'/report.pdf'))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('an inspection report can be shared and sent to tenant and owner', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = inspectionOrg($owner);
    $property = inspectionProperty($organization, $owner);
    $unit = $property->units()->create(['name' => 'A1', 'created_by' => $owner->id]);
    $person = Person::create([
        'first_name' => 'Tenant',
        'last_name' => 'Person',
        'email' => 'tenant@example.com',
        'status' => 'active',
    ]);

    Lease::create([
        'person_id' => $person->id,
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'rent_amount' => 10000,
        'rent_frequency' => 'monthly',
        'starts_at' => '2026-01-01',
        'status' => 'active',
    ]);

    $inspection = Inspection::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'title' => 'Move-out walkthrough',
        'inspection_date' => '2026-01-10',
        'ai_report' => [
            'overall_condition' => 'good',
            'areas' => [['area' => 'Kitchen', 'condition' => 'good', 'issues' => 'None']],
            'recommendations' => ['None'],
        ],
        'report_generated_at' => now(),
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->post(inspectionUrl($organization, '/sunset-heights/inspections/'.$inspection->id.'/send'))
        ->assertRedirect();

    Mail::assertSent(InspectionReportMail::class, fn ($mail) => $mail->hasTo('tenant@example.com'));
    Mail::assertSent(InspectionReportMail::class, fn ($mail) => $mail->hasTo($owner->email));

    $share = app(DocumentSharing::class)->forInspectionReport($inspection, $owner);

    $this->get(route('shared.documents.show', $share->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('shared/inspection-report')
            ->where('inspection.title', 'Move-out walkthrough'));

    $this->get(route('shared.documents.pdf', $share->token))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->assertDatabaseHas('notifications', [
        'organization_id' => $organization->id,
        'event' => 'inspection_report',
        'status' => 'sent',
    ]);
});

test('inspection acknowledgement is recorded and shown on the shared report', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = inspectionOrg($owner);
    $property = inspectionProperty($organization, $owner);
    $unit = $property->units()->create(['name' => 'A1', 'created_by' => $owner->id]);

    $inspection = Inspection::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'title' => 'Move-out walkthrough',
        'inspection_date' => '2026-01-10',
        'ai_report' => ['overall_condition' => 'good', 'areas' => [], 'recommendations' => []],
        'report_generated_at' => now(),
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->post(inspectionUrl($organization, '/sunset-heights/inspections/'.$inspection->id.'/acknowledge'), [
            'acknowledged_by_name' => 'Jane Tenant',
            'acknowledged_at' => '2026-01-12',
            'acknowledgement_notes' => 'Received and agreed.',
        ])
        ->assertRedirect();

    expect($inspection->fresh()->acknowledged_by_name)->toBe('Jane Tenant');

    $share = app(DocumentSharing::class)->forInspectionReport($inspection, $owner);

    $this->get(route('shared.documents.show', $share->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('shared/inspection-report')
            ->where('inspection.acknowledged_by_name', 'Jane Tenant')
            ->where('inspection.acknowledgement_notes', 'Received and agreed.'));
});

test('inspection report delivery is queued per recipient and can be retried', function () {
    Illuminate\Support\Facades\Queue::fake();

    $owner = User::factory()->create(['onboarded_at' => now(), 'phone' => '+254700111222']);
    $organization = inspectionOrg($owner);
    $property = inspectionProperty($organization, $owner);
    $unit = $property->units()->create(['name' => 'A1', 'created_by' => $owner->id]);
    $person = Person::create([
        'first_name' => 'Tenant',
        'last_name' => 'Person',
        'email' => 'tenant@example.com',
        'phone' => '+254733000111',
        'status' => 'active',
    ]);

    Lease::create([
        'person_id' => $person->id,
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'rent_amount' => 10000,
        'rent_frequency' => 'monthly',
        'starts_at' => '2026-01-01',
        'status' => 'active',
    ]);

    $inspection = Inspection::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'title' => 'Move-out walkthrough',
        'inspection_date' => '2026-01-10',
        'ai_report' => ['overall_condition' => 'good', 'areas' => [], 'recommendations' => []],
        'report_generated_at' => now(),
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->post(inspectionUrl($organization, '/sunset-heights/inspections/'.$inspection->id.'/send'))
        ->assertRedirect();

    Queue::assertPushed(SendInspectionReportJob::class, 4);

    $delivery = InspectionReportDelivery::query()
        ->where('channel', 'email')
        ->where('address', 'tenant@example.com')
        ->firstOrFail();

    Mail::fake();

    (new SendInspectionReportJob($delivery->id))->handle(
        app(InspectionReportService::class),
        app(InspectionReportPdfStore::class),
        app(NotificationService::class),
    );

    Mail::assertSent(InspectionReportMail::class, fn ($mail) => $mail->hasTo('tenant@example.com'));
    expect($delivery->fresh()->status)->toBe(InspectionReportDelivery::STATUS_SENT);

    $delivery->forceFill([
        'status' => InspectionReportDelivery::STATUS_FAILED,
        'error' => 'SMTP rejected.',
    ])->save();

    $this->actingAs($owner)
        ->post(inspectionUrl($organization, '/sunset-heights/inspections/'.$inspection->id.'/deliveries/'.$delivery->id.'/retry'))
        ->assertRedirect();

    expect($delivery->fresh()->status)->toBe(InspectionReportDelivery::STATUS_QUEUED);
});

test('a tenant can acknowledge their inspection report in the portal', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = inspectionOrg($owner);
    $property = inspectionProperty($organization, $owner);
    $unit = $property->units()->create(['name' => 'A1', 'created_by' => $owner->id]);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $person = Person::create([
        'first_name' => 'Tenant',
        'last_name' => 'Person',
        'email' => $tenant->email,
        'status' => 'active',
    ]);
    $tenant->forceFill(['person_id' => $person->id])->save();

    Lease::create([
        'person_id' => $person->id,
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'rent_amount' => 10000,
        'rent_frequency' => 'monthly',
        'starts_at' => '2026-01-01',
        'status' => 'active',
    ]);

    $inspection = Inspection::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'title' => 'Move-in inspection',
        'inspection_date' => '2026-01-10',
        'ai_report' => ['overall_condition' => 'good', 'areas' => [], 'recommendations' => []],
        'report_generated_at' => now(),
        'created_by' => $owner->id,
    ]);

    $this->actingAs($tenant)
        ->get('/searcher/inspections')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('searcher/inspections')
            ->has('inspections', 1));

    $this->actingAs($tenant)
        ->post('/searcher/inspections/'.$inspection->id.'/acknowledge', [
            'acknowledged_by_name' => 'Tenant Person',
            'acknowledgement_notes' => 'Looks good.',
        ])
        ->assertRedirect();

    expect($inspection->fresh()->acknowledged_by_name)->toBe('Tenant Person');
});

test('inspection report pdfs are cached per inspection', function () {
    Storage::fake(StorageLayout::disk());

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = inspectionOrg($owner);
    $property = inspectionProperty($organization, $owner);
    $unit = $property->units()->create(['name' => 'A1', 'created_by' => $owner->id]);
    $inspection = Inspection::create([
        'organization_id' => $organization->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'title' => 'Cached inspection',
        'inspection_date' => '2026-01-10',
        'ai_report' => ['overall_condition' => 'good', 'areas' => [], 'recommendations' => []],
        'report_generated_at' => now(),
        'created_by' => $owner->id,
    ]);

    $store = app(InspectionReportPdfStore::class);
    $first = $store->path($inspection);
    Storage::disk(StorageLayout::disk())->put($first, 'cached');
    $second = $store->path($inspection);

    expect($second)->toBe($first)
        ->and(Storage::disk(StorageLayout::disk())->get($second))->toBe('cached');
});
