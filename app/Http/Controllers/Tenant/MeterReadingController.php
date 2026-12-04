<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Charges\DeleteMeterReading;
use App\Actions\Charges\ImportMeterReadings;
use App\Actions\Charges\RecordMeterReadings;
use App\Actions\Charges\UpdateMeterReading;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\DestroyMeterReadingRequest;
use App\Http\Requests\Tenant\ImportMeterReadingsRequest;
use App\Http\Requests\Tenant\RecordMeterReadingsRequest;
use App\Http\Requests\Tenant\UpdateMeterReadingRequest;
use App\Models\MeterReading;
use App\Services\MeterReadingService;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MeterReadingController extends Controller
{
    public function index(Request $request, MeterReadingService $service): Response
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        return Inertia::render('simple/meter-readings', $service->payload(
            $request->user(),
            $organization,
            $request->integer('year') ?: null,
            $request->integer('month') ?: null,
            $request->integer('unit') ?: null,
        ));
    }

    public function store(RecordMeterReadingsRequest $request, RecordMeterReadings $record): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $validated = $request->validated();

        $count = $record->handle(
            $request->user(),
            $organization,
            $validated['name'],
            $validated['read_on'],
            $validated['rows'],
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$count} reading".($count === 1 ? '' : 's').' recorded.',
        ]);

        return redirect()->route('tenant.meter-readings.index');
    }

    public function template(Request $request, MeterReadingService $service): StreamedResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $payload = $service->payload($request->user(), $organization);

        return response()->streamDownload(function () use ($payload): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['service', 'unit_id', 'lease_id', 'unit', 'property', 'previous_reading', 'current_reading', 'rate', 'is_reset']);

            foreach ($payload['units'] as $unit) {
                foreach ($payload['property_services'][$unit['property_id']] ?? [] as $serviceRow) {
                    if (! $serviceRow['is_active']) {
                        continue;
                    }

                    $last = $unit['last_readings'][$serviceRow['name']] ?? null;

                    fputcsv($out, [
                        $serviceRow['name'],
                        $unit['unit_id'],
                        $unit['lease_id'],
                        $unit['unit_name'],
                        $unit['property_name'],
                        $last['current_reading'] ?? '0.00',
                        '',
                        $last['rate'] ?? $serviceRow['default_rate'],
                        '0',
                    ]);
                }
            }

            fclose($out);
        }, 'meter-round-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }

    public function import(ImportMeterReadingsRequest $request, ImportMeterReadings $import): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        abort_if($handle === false, 422, 'The CSV file could not be read.');

        $header = fgetcsv($handle);
        $header = array_map(fn ($value): string => strtolower(trim((string) $value)), $header ?: []);
        $required = ['unit_id', 'lease_id', 'current_reading', 'rate'];

        abort_if(array_diff($required, $header) !== [], 422, 'The CSV needs unit_id, lease_id, current_reading and rate columns.');
        abort_if(
            ! in_array('service', $header, true) && ! filled($request->validated()['name'] ?? null),
            422,
            'Add a service column or choose a service before importing.',
        );

        $rows = [];
        $line = 1;

        while (($data = fgetcsv($handle)) !== false) {
            $line++;
            $row = array_combine($header, array_pad($data, count($header), ''));

            if (! is_array($row) || trim((string) ($row['current_reading'] ?? '')) === '') {
                continue;
            }

            $rows[] = [
                'unit_id' => (int) $row['unit_id'],
                'lease_id' => (int) $row['lease_id'],
                'current_reading' => trim((string) $row['current_reading']),
                'rate' => trim((string) $row['rate']),
                'name' => trim((string) ($row['service'] ?? '')),
                'is_reset' => in_array(strtolower(trim((string) ($row['is_reset'] ?? ''))), ['1', 'yes', 'true'], true),
            ];
        }

        fclose($handle);

        if ($rows === []) {
            Inertia::flash('import_errors', ['No filled current_reading rows were found.']);

            return back();
        }

        $result = $import->handle(
            $request->user(),
            $organization,
            (string) ($request->validated()['name'] ?? ''),
            $request->validated()['read_on'],
            $rows,
        );

        if ($result['errors'] !== []) {
            Inertia::flash('import_errors', $result['errors']);
        }

        if ($result['created'] === 0) {
            return back();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$result['created']} reading".($result['created'] === 1 ? '' : 's').' imported'
                .($result['errors'] !== [] ? ', some rows need attention.' : '.'),
        ]);

        return redirect()->route('tenant.meter-readings.index');
    }

    public function export(Request $request, MeterReadingService $service): StreamedResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $payload = $service->payload(
            $request->user(),
            $organization,
            $request->integer('year') ?: null,
            $request->integer('month') ?: null,
            $request->integer('unit') ?: null,
        );

        return response()->streamDownload(function () use ($payload): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['date', 'service', 'unit', 'tenant', 'previous_reading', 'current_reading', 'consumption', 'rate', 'amount', 'currency']);

            foreach ($payload['history'] as $row) {
                fputcsv($out, [
                    $row['date'],
                    $row['name'],
                    $row['unit_name'],
                    $row['tenant_name'],
                    $row['previous_reading'],
                    $row['current_reading'],
                    $row['consumption'],
                    $row['rate'],
                    $row['amount'],
                    $row['currency'],
                ]);
            }

            fclose($out);
        }, 'meter-readings-'.$payload['period']['year'].'-'.str_pad((string) $payload['period']['month'], 2, '0', STR_PAD_LEFT).'.csv', ['Content-Type' => 'text/csv']);
    }

    public function update(
        UpdateMeterReadingRequest $request,
        MeterReading $reading,
        UpdateMeterReading $update,
    ): RedirectResponse {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $update->handle($reading, $organization, $request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Reading updated.']);

        return back();
    }

    public function destroy(
        DestroyMeterReadingRequest $request,
        MeterReading $reading,
        DeleteMeterReading $delete,
    ): RedirectResponse {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $delete->handle($reading, $organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Reading and its charge removed.']);

        return back();
    }
}
