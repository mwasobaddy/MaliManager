<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Statements\QueueCombinedOwnerStatements;
use App\Actions\Statements\QueueOwnerStatements;
use App\Actions\Statements\RecordOwnerPayout;
use App\Actions\Statements\RetryOwnerStatementDelivery;
use App\Enums\SubPermissionKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateOwnerFeeRulesRequest;
use App\Http\Requests\Tenant\UpdateOwnerRecipientsRequest;
use App\Models\BankStatementImport;
use App\Models\BankStatementLine;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\OwnerPayout;
use App\Models\OwnerPayoutImport;
use App\Models\OwnerStatementDelivery;
use App\Models\Property;
use App\Services\BankStatementMatcher;
use App\Services\CombinedOwnerStatementService;
use App\Services\DocumentSharing;
use App\Services\OwnerCatchupPlanner;
use App\Services\OwnerPayoutReconciliationService;
use App\Services\OwnerRecipientService;
use App\Services\OwnerStatementService;
use App\Services\OwnerStatementTermsService;
use App\Services\StaffService;
use App\Services\StatementBrandingService;
use App\Support\TenancyContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

        $combined = app(CombinedOwnerStatementService::class)
            ->forOrganization($organization, $year, $month, $propertyIds);
        $combinedShare = $sharing->forOwnerStatementCombined($organization, $year, $month, $request->user());

        $payload['combined'] = [
            ...$combined,
            'share_url' => $sharing->url($combinedShare),
            'pdf_url' => $sharing->pdfUrl($combinedShare),
            'revoke_url' => route('tenant.document-shares.revoke', $combinedShare),
        ];

        $payload['branding'] = $branding->optionsFor($organization, $propertyIds);
        $payload['recipients'] = app(OwnerRecipientService::class)->optionsFor($organization, $propertyIds);
        $payload['can_manage_branding'] = $isOwner
            || $request->user()->hasSubPermission($organization, SubPermissionKey::PropertyEdit);
        $payload['can_manage_organization_branding'] = $isOwner;
        $payload['can_manage_recipients'] = $payload['can_manage_branding'];
        $payload['can_manage_fee_rules'] = $payload['can_manage_branding'];
        $payload['can_manage_payouts'] = $isOwner;
        $payload['payouts'] = OwnerPayout::query()
            ->where('organization_id', $organization->id)
            ->where('year', $year)
            ->where('month', $month)
            ->whereIn('property_id', $propertyIds)
            ->get()
            ->map(fn (OwnerPayout $payout): array => [
                'id' => $payout->id,
                'property_id' => $payout->property_id,
                'currency' => $payout->currency,
                'amount' => $payout->amount,
                'method' => $payout->method,
                'reference' => $payout->reference,
                'status' => $payout->status,
                'paid_on' => $payout->paid_on?->toDateString(),
                'notes' => $payout->notes,
            ])
            ->all();
        $payload['can_send'] = $isOwner;

        $deliveryRows = OwnerStatementDelivery::query()
            ->where('organization_id', $organization->id)
            ->where('year', $year)
            ->where('month', $month)
            ->with('property:id,name')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $combinedShareUrl = (string) ($payload['combined']['share_url'] ?? '');
        $mapDelivery = function (OwnerStatementDelivery $delivery) use ($shareUrls, $combinedShareUrl, $periodLabel): array {
            $whatsapp = null;
            $isCombined = $delivery->kind === 'combined';
            $propertyName = $isCombined ? 'All properties' : ($delivery->property?->name ?? 'Property');
            $shareUrl = $isCombined ? $combinedShareUrl : ($shareUrls[$delivery->property_id] ?? '');

            if ($delivery->channel === 'sms' && filled($delivery->address)) {
                $text = 'Owner statement — '.$propertyName.' · '.$periodLabel.': '.$shareUrl;
                $whatsapp = 'https://wa.me/'.preg_replace('/\D/', '', (string) $delivery->address)
                    .'?text='.rawurlencode($text);
            }

            return [
                'id' => $delivery->id,
                'property_name' => $propertyName,
                'channel' => $delivery->channel,
                'address' => $delivery->address,
                'run_id' => $delivery->run_id,
                'status' => $delivery->status,
                'error' => $delivery->error,
                'attempts' => $delivery->attempts,
                'sent_at' => $delivery->sent_at?->toDateTimeString(),
                'whatsapp_url' => $whatsapp,
            ];
        };

        $payload['deliveries'] = $deliveryRows->map($mapDelivery)->all();
        $payload['delivery_runs'] = $deliveryRows
            ->groupBy(fn (OwnerStatementDelivery $delivery): string => (string) ($delivery->run_id ?? 'legacy'))
            ->map(function ($rows, string $runId) use ($mapDelivery): array {
                return [
                    'run_id' => $runId,
                    'created_at' => $rows->min('created_at')?->toDateTimeString(),
                    'total' => $rows->count(),
                    'sent' => $rows->where('status', OwnerStatementDelivery::STATUS_SENT)->count(),
                    'failed' => $rows->where('status', OwnerStatementDelivery::STATUS_FAILED)->count(),
                    'queued' => $rows->where('status', OwnerStatementDelivery::STATUS_QUEUED)->count(),
                    'skipped' => $rows->where('status', OwnerStatementDelivery::STATUS_SKIPPED)->count(),
                    'deliveries' => $rows->map($mapDelivery)->values()->all(),
                ];
            })
            ->values()
            ->all();

        $payload['settings'] = [
            'auto_send' => (bool) ($organization->settings['owner_statement_auto_send'] ?? false),
            'send_day' => (int) ($organization->settings['owner_statement_send_day'] ?? 1),
        ];
        $payload['combined_settings'] = [
            'auto_send' => (bool) ($organization->settings['owner_combined_auto_send'] ?? false),
            'send_day' => (int) ($organization->settings['owner_combined_send_day'] ?? 1),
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

    public function resendRun(Request $request, string $run, RetryOwnerStatementDelivery $retry): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $deliveries = OwnerStatementDelivery::query()
            ->where('organization_id', $organization->id)
            ->where('year', (int) $validated['year'])
            ->where('month', (int) $validated['month'])
            ->where('run_id', $run)
            ->whereIn('status', [OwnerStatementDelivery::STATUS_FAILED, OwnerStatementDelivery::STATUS_SKIPPED])
            ->get();

        foreach ($deliveries as $delivery) {
            $retry->handle($delivery, $organization);
        }

        Inertia::flash('toast', [
            'type' => $deliveries->isEmpty() ? 'warning' : 'success',
            'message' => $deliveries->count().' recipient'.($deliveries->count() === 1 ? '' : 's').' queued again.',
        ]);

        return back();
    }

    public function recordPayout(Request $request, RecordOwnerPayout $record): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $validated = $request->validate([
            'property_id' => ['required', 'integer'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'currency' => ['required', 'string', 'size:3'],
            'amount' => ['required', 'numeric', 'min:0'],
            'method' => ['required', 'string', Rule::in(['bank', 'cash', 'mpesa', 'cheque', 'other'])],
            'reference' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'string', Rule::in(['pending', 'paid', 'cancelled'])],
            'paid_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $property = $organization->properties()->whereKey((int) $validated['property_id'])->firstOrFail();
        $record->create($request->user(), $organization, $property, $validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Owner payout saved.']);

        return back();
    }

    public function updatePayout(Request $request, OwnerPayout $payout, RecordOwnerPayout $record): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);
        abort_unless($payout->organization_id === $organization->id, 404);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0'],
            'method' => ['required', 'string', Rule::in(['bank', 'cash', 'mpesa', 'cheque', 'other'])],
            'reference' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'string', Rule::in(['pending', 'paid', 'cancelled'])],
            'paid_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $record->update($request->user(), $payout, $validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Owner payout updated.']);

        return back();
    }

    public function deletePayout(Request $request, OwnerPayout $payout, RecordOwnerPayout $record): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);
        abort_unless($payout->organization_id === $organization->id, 404);

        $record->remove($request->user(), $payout);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Owner payout deleted.']);

        return back();
    }

    public function payoutReconciliation(
        Request $request,
        OwnerPayoutReconciliationService $service,
    ): Response {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $year = $request->integer('year') ?: (int) now()->year;
        $month = $request->integer('month') ?: (int) now()->month;
        $propertyIds = $organization->properties()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $propertyFilter = $request->integer('property') ?: null;
        $currencyFilter = strtoupper((string) $request->query('currency', '')) ?: null;
        $reconciliation = $service->forOrganization(
            $organization,
            $year,
            $month,
            $propertyIds,
            $propertyFilter,
            $currencyFilter,
        );

        return Inertia::render('simple/owner-payout-reconciliation', [
            'period' => [
                'year' => $year,
                'month' => $month,
                'label' => CarbonImmutable::create($year, $month, 1)->translatedFormat('F Y'),
            ],
            'rows' => $reconciliation['rows'],
            'totals' => $reconciliation['totals'],
            'ageing' => $reconciliation['ageing'],
            'filters' => ['property' => $propertyFilter, 'currency' => $currencyFilter],
            'properties' => $organization->properties()->orderBy('name')->get(['id', 'name'])->all(),
            'currencies' => Lease::query()
                ->where('organization_id', $organization->id)
                ->pluck('currency')
                ->map(fn ($currency): string => strtoupper((string) $currency))
                ->unique()
                ->values()
                ->all(),
        ]);
    }

    public function payoutReconciliationCsv(
        Request $request,
        OwnerPayoutReconciliationService $service,
    ): StreamedResponse {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $year = $request->integer('year') ?: (int) now()->year;
        $month = $request->integer('month') ?: (int) now()->month;
        $propertyIds = $organization->properties()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $propertyFilter = $request->integer('property') ?: null;
        $currencyFilter = strtoupper((string) $request->query('currency', '')) ?: null;
        $rows = $service->forOrganization(
            $organization,
            $year,
            $month,
            $propertyIds,
            $propertyFilter,
            $currencyFilter,
        )['rows'];

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Property', 'Currency', 'Distribution', 'Paid', 'Pending', 'Variance', 'Payouts', 'Status']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['property'],
                    $row['currency'],
                    $row['distribution'],
                    $row['paid'],
                    $row['pending'],
                    $row['variance'],
                    $row['payouts'],
                    $row['status'],
                ]);
            }

            fclose($handle);
        }, 'owner-payouts-'.$year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT).'.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function catchupPreview(Request $request, OwnerCatchupPlanner $planner): Response
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        return Inertia::render('simple/owner-catchup-preview', [
            'property_plan' => $planner->propertyPlan($organization),
            'combined_months' => $planner->combinedMonths($organization),
        ]);
    }

    public function bankLines(Request $request): Response
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $status = (string) $request->query('status', '');
        $lines = BankStatementLine::query()
            ->with('payout:id,reference,amount,property_id')
            ->where('organization_id', $organization->id)
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderByDesc('statement_date')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $import = $request->integer('import')
            ? BankStatementImport::query()->where('organization_id', $organization->id)->find($request->integer('import'))
            : null;

        return Inertia::render('simple/owner-bank-lines', [
            'status' => $status,
            'payouts' => OwnerPayout::query()
                ->where('organization_id', $organization->id)
                ->where('status', OwnerPayout::STATUS_PAID)
                ->orderByDesc('paid_on')
                ->limit(200)
                ->get(['id', 'reference', 'amount', 'currency', 'paid_on'])
                ->map(fn (OwnerPayout $payout): array => [
                    'id' => $payout->id,
                    'reference' => $payout->reference,
                    'amount' => $payout->amount,
                    'currency' => $payout->currency,
                    'paid_on' => $payout->paid_on?->toDateString(),
                ])->all(),
            'import_summary' => $import !== null ? [
                'id' => $import->id,
                'imported' => $import->imported,
                'matched' => $import->matched,
                'unmatched' => $import->unmatched,
                'skipped' => $import->skipped,
                'errors' => count($import->errors ?? []),
                'errors_url' => route('tenant.owner-statements.payouts.bank-import-errors', $import),
            ] : null,
            'lines' => $lines->map(fn (BankStatementLine $line): array => [
                'id' => $line->id,
                'source' => $line->source,
                'statement_date' => $line->statement_date->toDateString(),
                'description' => $line->description,
                'reference' => $line->reference,
                'amount' => $line->amount,
                'currency' => $line->currency,
                'status' => $line->status,
                'match_score' => $line->match_score,
                'payout_reference' => $line->payout?->reference,
            ])->all(),
        ]);
    }

    public function importBankLines(Request $request, BankStatementMatcher $matcher): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);

        $handle = fopen((string) $request->file('file')?->getRealPath(), 'r');
        $header = $handle !== false ? fgetcsv($handle) : false;

        if (! is_array($header)) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'The CSV could not be read.']);

            return back();
        }

        $header = array_map(fn ($column): string => strtolower(trim((string) $column)), $header);
        $matched = 0;
        $unmatched = 0;
        $skipped = 0;
        $errors = [];
        $lineNumber = 1;

        while ($handle !== false && ($row = fgetcsv($handle)) !== false) {
            $lineNumber++;

            if ($row === [null] || count($row) !== count($header)) {
                $skipped++;
                $errors[] = ['row' => $lineNumber, 'message' => 'Wrong number of columns.'];

                continue;
            }

            $data = array_combine($header, $row) ?: [];

            if (! is_numeric($data['amount'] ?? null)
                || strlen((string) ($data['currency'] ?? '')) !== 3
                || ! filled($data['date'] ?? null)) {
                $skipped++;
                $errors[] = ['row' => $lineNumber, 'message' => 'Invalid date, amount or currency.'];

                continue;
            }

            $reference = trim((string) ($data['reference'] ?? ''));

            if ($reference !== '' && BankStatementLine::query()
                ->where('organization_id', $organization->id)
                ->where('statement_date', (string) $data['date'])
                ->where('currency', strtoupper((string) $data['currency']))
                ->where('reference', $reference)
                ->where('amount', number_format((float) $data['amount'], 2, '.', ''))
                ->exists()) {
                $skipped++;
                $errors[] = ['row' => $lineNumber, 'message' => 'Duplicate bank line skipped.'];

                continue;
            }

            try {
                $line = BankStatementLine::create([
                    'organization_id' => $organization->id,
                    'imported_by' => $request->user()->id,
                    'source' => in_array((string) ($data['source'] ?? 'bank'), ['bank', 'mpesa'], true)
                        ? (string) ($data['source'] ?? 'bank')
                        : 'bank',
                    'statement_date' => (string) $data['date'],
                    'description' => filled($data['description'] ?? null) ? (string) $data['description'] : null,
                    'reference' => filled($data['reference'] ?? null) ? (string) $data['reference'] : null,
                    'amount' => number_format((float) $data['amount'], 2, '.', ''),
                    'currency' => strtoupper((string) $data['currency']),
                ]);

                if ($matcher->match($organization, $line)) {
                    $matched++;
                } else {
                    $unmatched++;
                }
            } catch (\Throwable $exception) {
                $skipped++;
                $errors[] = ['row' => $lineNumber, 'message' => $exception->getMessage()];
            }
        }

        if ($handle !== false) {
            fclose($handle);
        }

        $import = BankStatementImport::create([
            'organization_id' => $organization->id,
            'created_by' => $request->user()->id,
            'imported' => $matched + $unmatched,
            'matched' => $matched,
            'unmatched' => $unmatched,
            'skipped' => $skipped,
            'errors' => $errors,
        ]);

        Inertia::flash('toast', [
            'type' => $matched > 0 ? 'success' : 'warning',
            'message' => $matched.' matched, '.$unmatched.' unmatched'
                .($skipped > 0 ? ", {$skipped} skipped." : '.'),
        ]);

        return redirect()->route('tenant.owner-statements.payouts.bank-lines', ['import' => $import->id]);
    }

    public function matchBankLine(Request $request, BankStatementLine $line): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);
        abort_unless($line->organization_id === $organization->id, 404);

        $validated = $request->validate(['payout_id' => ['required', 'integer']]);
        $payout = OwnerPayout::query()
            ->where('organization_id', $organization->id)
            ->findOrFail((int) $validated['payout_id']);

        $line->forceFill([
            'matched_payout_id' => $payout->id,
            'status' => BankStatementLine::STATUS_MATCHED,
            'match_score' => 99,
        ])->save();

        activity()->inLog('statements')->performedOn($line)->causedBy($request->user())
            ->withProperties(['payout_id' => $payout->id])
            ->log('Matched bank line to owner payout');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bank line matched.']);

        return back();
    }

    public function unmatchBankLine(Request $request, BankStatementLine $line): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);
        abort_unless($line->organization_id === $organization->id, 404);

        $line->forceFill([
            'matched_payout_id' => null,
            'status' => BankStatementLine::STATUS_UNMATCHED,
            'match_score' => 0,
        ])->save();

        activity()->inLog('statements')->performedOn($line)->causedBy($request->user())
            ->log('Unmatched bank line from owner payout');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bank line unmatched.']);

        return back();
    }

    public function bankImports(Request $request): Response
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        return Inertia::render('simple/owner-bank-imports', [
            'imports' => BankStatementImport::query()
                ->where('organization_id', $organization->id)
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->map(fn (BankStatementImport $import): array => [
                    'id' => $import->id,
                    'created_at' => $import->created_at?->toDateTimeString(),
                    'imported' => $import->imported,
                    'matched' => $import->matched,
                    'unmatched' => $import->unmatched,
                    'skipped' => $import->skipped,
                    'errors' => count($import->errors ?? []),
                    'errors_url' => route('tenant.owner-statements.payouts.bank-import-errors', $import),
                ])->all(),
        ]);
    }

    public function bankImportErrors(Request $request, BankStatementImport $import): StreamedResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);
        abort_unless($import->organization_id === $organization->id, 404);

        return response()->streamDownload(function () use ($import): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['row', 'message']);

            foreach ($import->errors ?? [] as $error) {
                fputcsv($handle, [$error['row'], $error['message']]);
            }

            fclose($handle);
        }, 'bank-import-errors-'.$import->id.'.csv', ['Content-Type' => 'text/csv']);
    }

    public function rematchBankLines(Request $request, BankStatementMatcher $matcher): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $matched = 0;

        foreach (BankStatementLine::query()
            ->where('organization_id', $organization->id)
            ->where('status', BankStatementLine::STATUS_UNMATCHED)
            ->get() as $line) {
            if ($matcher->match($organization, $line)) {
                $matched++;
            }
        }

        Inertia::flash('toast', ['type' => $matched > 0 ? 'success' : 'warning', 'message' => $matched.' line'.($matched === 1 ? '' : 's').' matched.']);

        return back();
    }

    public function ignoreBankLine(Request $request, BankStatementLine $line): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);
        abort_unless($line->organization_id === $organization->id, 404);

        $line->forceFill(['status' => BankStatementLine::STATUS_IGNORED])->save();

        activity()->inLog('statements')->performedOn($line)->causedBy($request->user())
            ->log('Ignored bank line');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bank line ignored.']);

        return back();
    }

    public function payoutImports(Request $request): Response
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $imports = OwnerPayoutImport::query()
            ->where('organization_id', $organization->id)
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return Inertia::render('simple/owner-payout-imports', [
            'imports' => $imports->map(fn (OwnerPayoutImport $import): array => [
                'id' => $import->id,
                'created_at' => $import->created_at?->toDateTimeString(),
                'imported' => $import->imported,
                'duplicates' => $import->duplicates,
                'skipped' => $import->skipped,
                'errors' => count($import->errors ?? []),
                'errors_url' => route('tenant.owner-statements.payouts.import-errors', $import),
            ])->all(),
        ]);
    }

    public function queueCatchup(
        Request $request,
        OwnerCatchupPlanner $planner,
        QueueOwnerStatements $propertyQueue,
        QueueCombinedOwnerStatements $combinedQueue,
    ): RedirectResponse {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $queued = 0;

        foreach ($planner->propertyPlan($organization) as $property) {
            foreach ($property['months'] as $month) {
                [$year, $monthNumber] = array_map('intval', explode('-', $month));
                $propertyQueue->handle($organization, $year, $monthNumber, [$property['property_id']]);
                $queued++;
            }
        }

        foreach ($planner->combinedMonths($organization) as $month) {
            [$year, $monthNumber] = array_map('intval', explode('-', $month));
            $combinedQueue->handle($organization, $year, $monthNumber);
            $queued++;
        }

        Inertia::flash('toast', [
            'type' => $queued > 0 ? 'success' : 'warning',
            'message' => $queued.' catch-up run'.($queued === 1 ? '' : 's').' queued.',
        ]);

        return back();
    }

    public function payoutAgeingCsv(
        Request $request,
        OwnerPayoutReconciliationService $service,
    ): StreamedResponse {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $year = $request->integer('year') ?: (int) now()->year;
        $month = $request->integer('month') ?: (int) now()->month;
        $propertyIds = $organization->properties()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $ageing = $service->forOrganization($organization, $year, $month, $propertyIds)['ageing'];

        return response()->streamDownload(function () use ($ageing): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['bucket', 'currency', 'variance']);

            foreach ($ageing as $bucket) {
                fputcsv($handle, [$bucket['bucket'], $bucket['currency'], $bucket['variance']]);
            }

            fclose($handle);
        }, 'owner-ageing-'.$year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT).'.csv', ['Content-Type' => 'text/csv']);
    }

    public function payoutHistory(Request $request): Response
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $filters = $this->payoutFilters($request);
        $payouts = $this->payoutHistoryQuery($organization, $filters)->paginate(25)->withQueryString();

        $import = $request->integer('import')
            ? OwnerPayoutImport::query()
                ->where('organization_id', $organization->id)
                ->find($request->integer('import'))
            : null;

        return Inertia::render('simple/owner-payout-history', [
            'import_summary' => $import !== null ? [
                'id' => $import->id,
                'imported' => $import->imported,
                'duplicates' => $import->duplicates,
                'skipped' => $import->skipped,
                'errors' => count($import->errors ?? []),
                'errors_url' => route('tenant.owner-statements.payouts.import-errors', $import),
            ] : null,
            'filters' => $filters,
            'payouts' => $payouts->getCollection()->map(fn (OwnerPayout $payout): array => $this->payoutRow($payout))->all(),
            'pagination' => [
                'current_page' => $payouts->currentPage(),
                'last_page' => $payouts->lastPage(),
                'total' => $payouts->total(),
                'per_page' => $payouts->perPage(),
            ],
            'properties' => $organization->properties()->orderBy('name')->get(['id', 'name'])->all(),
            'currencies' => Lease::query()
                ->where('organization_id', $organization->id)
                ->pluck('currency')
                ->map(fn ($currency): string => strtoupper((string) $currency))
                ->unique()
                ->values()
                ->all(),
        ]);
    }

    public function payoutHistoryCsv(Request $request): StreamedResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $filters = $this->payoutFilters($request);
        $payouts = $this->payoutHistoryQuery($organization, $filters)->get();

        return response()->streamDownload(function () use ($payouts): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Property', 'Year', 'Month', 'Currency', 'Amount', 'Method', 'Reference', 'Status', 'Paid on', 'Notes']);

            foreach ($payouts as $payout) {
                fputcsv($handle, [
                    $payout->property?->name,
                    $payout->year,
                    $payout->month,
                    $payout->currency,
                    $payout->amount,
                    $payout->method,
                    $payout->reference,
                    $payout->status,
                    $payout->paid_on?->toDateString(),
                    $payout->notes,
                ]);
            }

            fclose($handle);
        }, 'owner-payouts.csv', ['Content-Type' => 'text/csv']);
    }

    public function payoutImportTemplate(): StreamedResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $properties = $organization->properties()->orderBy('name')->get(['slug']);

        return response()->streamDownload(function () use ($properties): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['property_slug', 'year', 'month', 'currency', 'amount', 'method', 'reference', 'status', 'paid_on', 'notes']);
            fputcsv($handle, [$properties->first()?->slug ?? 'property-slug', now()->year, now()->month, 'KES', '1000.00', 'bank', 'PAY-001', 'paid', now()->toDateString(), '']);

            fclose($handle);
        }, 'owner-payout-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function importPayouts(Request $request, RecordOwnerPayout $record): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);

        $handle = fopen((string) $request->file('file')?->getRealPath(), 'r');
        $header = $handle !== false ? fgetcsv($handle) : false;

        if (! is_array($header)) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'The CSV could not be read.']);

            return back();
        }

        $header = array_map(fn ($column): string => strtolower(trim((string) $column)), $header);
        $imported = 0;
        $duplicates = 0;
        $skipped = 0;
        $errors = [];
        $line = 1;

        while ($handle !== false && ($row = fgetcsv($handle)) !== false) {
            $line++;

            if ($row === [null] || count($row) !== count($header)) {
                $skipped++;
                $errors[] = ['row' => $line, 'message' => 'Wrong number of columns.'];

                continue;
            }

            $data = array_combine($header, $row) ?: [];
            $property = $organization->properties()->where('slug', trim((string) ($data['property_slug'] ?? '')))->first();

            if ($property === null) {
                $skipped++;
                $errors[] = ['row' => $line, 'message' => 'Unknown property slug.'];

                continue;
            }

            if (! is_numeric($data['year'] ?? null)
                || ! is_numeric($data['month'] ?? null)
                || ! is_numeric($data['amount'] ?? null)
                || strlen((string) ($data['currency'] ?? '')) !== 3
                || ! in_array((string) ($data['method'] ?? ''), ['bank', 'cash', 'mpesa', 'cheque', 'other'], true)
                || ! in_array((string) ($data['status'] ?? ''), ['pending', 'paid', 'cancelled'], true)) {
                $skipped++;
                $errors[] = ['row' => $line, 'message' => 'Invalid period, currency, amount, method or status.'];

                continue;
            }

            $currency = strtoupper((string) $data['currency']);
            $reference = trim((string) ($data['reference'] ?? ''));

            if ($reference !== '' && OwnerPayout::query()
                ->where('organization_id', $organization->id)
                ->where('property_id', $property->id)
                ->where('year', (int) $data['year'])
                ->where('month', (int) $data['month'])
                ->where('currency', $currency)
                ->where('reference', $reference)
                ->where('amount', number_format((float) $data['amount'], 2, '.', ''))
                ->exists()) {
                $duplicates++;
                $errors[] = ['row' => $line, 'message' => 'Duplicate payout skipped.'];

                continue;
            }

            try {
                $record->create($request->user(), $organization, $property, [
                    'year' => (int) $data['year'],
                    'month' => (int) $data['month'],
                    'currency' => $currency,
                    'amount' => (float) $data['amount'],
                    'method' => (string) $data['method'],
                    'reference' => $reference !== '' ? $reference : null,
                    'status' => (string) $data['status'],
                    'paid_on' => filled($data['paid_on'] ?? null) ? (string) $data['paid_on'] : null,
                    'notes' => $data['notes'] ?? null,
                ]);
                $imported++;
            } catch (\Throwable $exception) {
                $skipped++;
                $errors[] = ['row' => $line, 'message' => $exception->getMessage()];
            }
        }

        if ($handle !== false) {
            fclose($handle);
        }

        $import = OwnerPayoutImport::create([
            'organization_id' => $organization->id,
            'created_by' => $request->user()->id,
            'imported' => $imported,
            'duplicates' => $duplicates,
            'skipped' => $skipped,
            'errors' => $errors,
        ]);

        Inertia::flash('toast', [
            'type' => $imported > 0 ? 'success' : 'warning',
            'message' => $imported.' payout'.($imported === 1 ? '' : 's').' imported'
                .($duplicates > 0 ? ", {$duplicates} duplicate".($duplicates === 1 ? '' : 's') : '')
                .($skipped > 0 ? ", {$skipped} skipped." : '.'),
        ]);

        return redirect()->route('tenant.owner-statements.payouts.history', ['import' => $import->id]);
    }

    public function payoutImportErrors(Request $request, OwnerPayoutImport $import): StreamedResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);
        abort_unless($import->organization_id === $organization->id, 404);

        return response()->streamDownload(function () use ($import): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['row', 'message']);

            foreach ($import->errors ?? [] as $error) {
                fputcsv($handle, [$error['row'], $error['message']]);
            }

            fclose($handle);
        }, 'payout-import-errors-'.$import->id.'.csv', ['Content-Type' => 'text/csv']);
    }

    private function payoutFilters(Request $request): array
    {
        return [
            'year' => $request->integer('year') ?: null,
            'month' => $request->integer('month') ?: null,
            'property' => $request->integer('property') ?: null,
            'currency' => strtoupper((string) $request->query('currency', '')) ?: null,
            'status' => (string) $request->query('status', '') ?: null,
        ];
    }

    private function payoutHistoryQuery(Organization $organization, array $filters): Builder
    {
        return OwnerPayout::query()
            ->with('property:id,name')
            ->where('organization_id', $organization->id)
            ->when($filters['year'], fn ($query, $year) => $query->where('year', $year))
            ->when($filters['month'], fn ($query, $month) => $query->where('month', $month))
            ->when($filters['property'], fn ($query, $property) => $query->where('property_id', $property))
            ->when($filters['currency'], fn ($query, $currency) => $query->where('currency', $currency))
            ->when($filters['status'], fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderByDesc('id');
    }

    private function payoutRow(OwnerPayout $payout): array
    {
        return [
            'id' => $payout->id,
            'property' => $payout->property?->name ?? 'Property',
            'year' => $payout->year,
            'month' => $payout->month,
            'currency' => $payout->currency,
            'amount' => $payout->amount,
            'method' => $payout->method,
            'reference' => $payout->reference,
            'status' => $payout->status,
            'paid_on' => $payout->paid_on?->toDateString(),
            'notes' => $payout->notes,
        ];
    }

    public function payoutReconciliationPdf(
        Request $request,
        OwnerPayoutReconciliationService $service,
    ): \Illuminate\Http\Response {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $year = $request->integer('year') ?: (int) now()->year;
        $month = $request->integer('month') ?: (int) now()->month;
        $propertyIds = $organization->properties()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $propertyFilter = $request->integer('property') ?: null;
        $currencyFilter = strtoupper((string) $request->query('currency', '')) ?: null;
        $reconciliation = $service->forOrganization(
            $organization,
            $year,
            $month,
            $propertyIds,
            $propertyFilter,
            $currencyFilter,
        );

        return Pdf::loadView('documents.owner-payout-reconciliation-pdf', [
            'organizationName' => $organization->name,
            'periodLabel' => CarbonImmutable::create($year, $month, 1)->translatedFormat('F Y'),
            'branding' => app(StatementBrandingService::class)->forProperty($organization, null, true),
            'rows' => $reconciliation['rows'],
            'totals' => $reconciliation['totals'],
            'ageing' => $reconciliation['ageing'],
        ])->download('owner-payouts-'.$year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT).'.pdf');
    }

    public function updateCombinedSettings(Request $request): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $validated = $request->validate([
            'auto_send' => ['required', 'boolean'],
            'send_day' => ['required', 'integer', 'min:1', 'max:28'],
        ]);

        $settings = $organization->settings ?? [];
        $settings['owner_combined_auto_send'] = (bool) $validated['auto_send'];
        $settings['owner_combined_send_day'] = (int) $validated['send_day'];
        $organization->settings = $settings;
        $organization->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Combined statement schedule saved.']);

        return back();
    }

    public function sendCombined(Request $request, QueueCombinedOwnerStatements $queue): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $result = $queue->handle($organization, (int) $validated['year'], (int) $validated['month']);

        Inertia::flash('toast', [
            'type' => $result['queued'] > 0 ? 'success' : 'warning',
            'message' => $result['queued'].' combined statement'.($result['queued'] === 1 ? '' : 's').' queued'
                .($result['skipped'] > 0 ? ', no owner email on the organization.' : '.'),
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

        $reserveCurrency = strtoupper((string) ($request->input('reserve_currency') ?: 'KES'));
        $terms = is_array($settings[OwnerStatementTermsService::RESERVE_TERMS_KEY] ?? null)
            ? $settings[OwnerStatementTermsService::RESERVE_TERMS_KEY]
            : [];
        $terms[$reserveCurrency] = [
            'reserve' => number_format((float) $request->input('owner_reserve', 0), 2, '.', ''),
            'target' => number_format((float) $request->input('owner_reserve_target', 0), 2, '.', ''),
            'release' => number_format((float) $request->input('owner_reserve_release', 0), 2, '.', ''),
        ];
        $settings[OwnerStatementTermsService::RESERVE_TERMS_KEY] = $terms;

        foreach ([
            OwnerStatementTermsService::RESERVE_KEY => 'owner_reserve',
            OwnerStatementTermsService::RESERVE_TARGET_KEY => 'owner_reserve_target',
            OwnerStatementTermsService::RESERVE_RELEASE_KEY => 'owner_reserve_release',
        ] as $key => $input) {
            $settings[$key] = number_format((float) $request->input($input, 0), 2, '.', '');
        }

        $settings[OwnerStatementTermsService::OPENING_BALANCE_KEY] = number_format(
            (float) $request->input('owner_opening_balance', 0),
            2,
            '.',
            '',
        );
        $property->settings = $settings;
        $property->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Owner recipients saved.']);

        return back();
    }

    public function updateFeeRules(UpdateOwnerFeeRulesRequest $request): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $property = $organization->properties()->whereKey($request->integer('property_id'))->firstOrFail();
        $settings = $property->settings ?? [];

        $rules = collect($request->input('rules', []))
            ->map(fn (array $rule): array => [
                'from' => (string) $rule['from'],
                'until' => filled($rule['until'] ?? null) ? (string) $rule['until'] : null,
                'currency' => filled($rule['currency'] ?? null) ? strtoupper((string) $rule['currency']) : null,
                'percent' => number_format((float) ($rule['percent'] ?? 0), 2, '.', ''),
                'fixed' => number_format((float) ($rule['fixed'] ?? 0), 2, '.', ''),
                'vat_percent' => number_format((float) ($rule['vat_percent'] ?? 0), 2, '.', ''),
                'minimum' => number_format((float) ($rule['minimum'] ?? 0), 2, '.', ''),
            ])
            ->sortBy('from')
            ->values()
            ->all();

        $settings[OwnerStatementTermsService::RULES_KEY] = $rules;

        // Keep the legacy single-rule fields in step for older readers.
        $latest = $rules[count($rules) - 1];
        $settings[OwnerStatementTermsService::FEE_PERCENT_KEY] = $latest['percent'];
        $settings[OwnerStatementTermsService::FEE_FIXED_KEY] = $latest['fixed'];
        $settings[OwnerStatementTermsService::FEE_VAT_KEY] = $latest['vat_percent'];
        $settings[OwnerStatementTermsService::FEE_MINIMUM_KEY] = $latest['minimum'];
        $settings[OwnerStatementTermsService::FEE_FROM_KEY] = $latest['from'];
        $settings[OwnerStatementTermsService::FEE_UNTIL_KEY] = $latest['until'];

        $property->settings = $settings;
        $property->save();

        activity()
            ->inLog('statements')
            ->performedOn($property)
            ->causedBy($request->user())
            ->withProperties(['rules' => $rules])
            ->log('Updated owner fee rules for '.$property->name);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fee rules saved.']);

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
