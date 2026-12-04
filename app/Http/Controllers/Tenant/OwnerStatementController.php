<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Statements\QueueOwnerStatements;
use App\Actions\Statements\RetryOwnerStatementDelivery;
use App\Enums\SubPermissionKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateOwnerRecipientsRequest;
use App\Models\OwnerStatementDelivery;
use App\Models\Property;
use App\Services\DocumentSharing;
use App\Services\OwnerRecipientService;
use App\Services\OwnerStatementService;
use App\Services\StaffService;
use App\Services\StatementBrandingService;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OwnerStatementController extends Controller
{
    public function index(
        Request $request,
        OwnerStatementService $service,
        StatementBrandingService $branding,
    ): Response {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $year = $request->integer('year') ?: (int) now()->year;
        $month = $request->integer('month') ?: (int) now()->month;
        $payload = $service->forOrganization($request->user(), $organization, $year, $month);

        $properties = Property::query()
            ->whereIn('id', array_map(fn (array $statement): int => (int) $statement['property']['id'], $payload['statements']))
            ->get()
            ->keyBy('id');

        $sharing = app(DocumentSharing::class);

        $payload['statements'] = array_map(function (array $statement) use ($properties, $request, $year, $month, $sharing): array {
            $propertyId = $statement['property']['id'] ?? null;
            $property = $propertyId !== null ? $properties->get($propertyId) : null;

            if ($property === null) {
                return $statement;
            }

            $share = $sharing->forOwnerStatement($property, $year, $month, $request->user());

            return [
                ...$statement,
                'share_url' => $sharing->url($share),
                'pdf_url' => $sharing->pdfUrl($share),
                'revoke_url' => route('tenant.document-shares.revoke', $share),
            ];
        }, $payload['statements']);

        $shareUrls = collect($payload['statements'])
            ->mapWithKeys(fn (array $statement): array => [
                (int) $statement['property']['id'] => (string) ($statement['share_url'] ?? ''),
            ])
            ->all();
        $periodLabel = (string) ($payload['period']['label'] ?? '');

        $isOwner = $request->user()->isOwnerOf($organization);
        $propertyIds = $isOwner
            ? $organization->properties()->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : array_values(array_map('intval', app(StaffService::class)->delegatedPropertyIds($request->user()->membershipFor($organization))));

        $payload['branding'] = $branding->optionsFor($organization, $propertyIds);
        $payload['recipients'] = app(OwnerRecipientService::class)->optionsFor($organization, $propertyIds);
        $payload['can_manage_branding'] = $isOwner
            || $request->user()->hasSubPermission($organization, SubPermissionKey::PropertyEdit);
        $payload['can_manage_organization_branding'] = $isOwner;
        $payload['can_manage_recipients'] = $payload['can_manage_branding'];
        $payload['can_send'] = $isOwner;

        $payload['deliveries'] = OwnerStatementDelivery::query()
            ->where('organization_id', $organization->id)
            ->where('year', $year)
            ->where('month', $month)
            ->with('property:id,name')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (OwnerStatementDelivery $delivery) use ($shareUrls, $periodLabel): array {
                $whatsapp = null;

                if ($delivery->channel === 'sms' && filled($delivery->address)) {
                    $text = 'Owner statement — '.($delivery->property?->name ?? 'Property')
                        .' · '.$periodLabel.': '.($shareUrls[$delivery->property_id] ?? '');
                    $whatsapp = 'https://wa.me/'.preg_replace('/\D/', '', (string) $delivery->address)
                        .'?text='.rawurlencode($text);
                }

                return [
                    'id' => $delivery->id,
                    'property_name' => $delivery->property?->name ?? 'Property',
                    'channel' => $delivery->channel,
                    'address' => $delivery->address,
                    'run_id' => $delivery->run_id,
                    'status' => $delivery->status,
                    'error' => $delivery->error,
                    'attempts' => $delivery->attempts,
                    'sent_at' => $delivery->sent_at?->toDateTimeString(),
                    'whatsapp_url' => $whatsapp,
                ];
            })
            ->all();

        $payload['settings'] = [
            'auto_send' => (bool) ($organization->settings['owner_statement_auto_send'] ?? false),
            'send_day' => (int) ($organization->settings['owner_statement_send_day'] ?? 1),
        ];

        return Inertia::render('simple/owner-statements', $payload);
    }

    public function send(Request $request, QueueOwnerStatements $queue): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $result = $queue->handle(
            $organization,
            (int) $validated['year'],
            (int) $validated['month'],
        );

        Inertia::flash('toast', [
            'type' => $result['queued'] > 0 ? 'success' : 'warning',
            'message' => $result['queued'].' owner statement'.($result['queued'] === 1 ? '' : 's').' queued'
                .($result['skipped'] > 0 ? ", {$result['skipped']} propert".($result['skipped'] === 1 ? 'y' : 'ies').' skipped (no contact).' : '.'),
        ]);

        return back();
    }

    public function updateRecipients(UpdateOwnerRecipientsRequest $request): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $property = $organization->properties()->whereKey($request->integer('property_id'))->firstOrFail();
        $settings = $property->settings ?? [];
        $settings[OwnerRecipientService::SETTINGS_KEY] = app(OwnerRecipientService::class)
            ->parse((string) $request->input('recipients', ''));
        $property->settings = $settings;
        $property->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Owner recipients saved.']);

        return back();
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $validated = $request->validate([
            'auto_send' => ['required', 'boolean'],
            'send_day' => ['required', 'integer', 'min:1', 'max:28'],
        ]);

        $settings = $organization->settings ?? [];
        $settings['owner_statement_auto_send'] = (bool) $validated['auto_send'];
        $settings['owner_statement_send_day'] = (int) $validated['send_day'];
        $organization->settings = $settings;
        $organization->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Owner statement schedule saved.']);

        return back();
    }

    public function retry(Request $request, OwnerStatementDelivery $delivery, RetryOwnerStatementDelivery $retry): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $retry->handle($delivery, $organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Owner statement queued again.']);

        return back();
    }
}
