<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Charges\DeleteMeterReading;
use App\Actions\Charges\RecordMeterReadings;
use App\Actions\Charges\UpdateMeterReading;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\DestroyMeterReadingRequest;
use App\Http\Requests\Tenant\RecordMeterReadingsRequest;
use App\Http\Requests\Tenant\UpdateMeterReadingRequest;
use App\Models\MeterReading;
use App\Services\MeterReadingService;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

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
