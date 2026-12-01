<?php

namespace App\Actions\Deposits;

use App\Actions\Inspections\CreateInspection;
use App\Actions\Inspections\GenerateInspectionReport;
use App\Models\DepositRefund;
use App\Models\Inspection;
use App\Models\User;
use App\Services\Service;
use Illuminate\Support\Facades\Log;

/**
 * Builds an AI condition summary from a refund's deduction photos: creates
 * a property inspection, copies every deduction photo onto it, and runs the
 * same vision report the inspections module uses. The refund keeps the
 * inspection id so the sheet can link straight to the report.
 *
 * AI is assistive here, never gating: without a configured credential the
 * inspection (with its photos) still stands and the report simply stays
 * pending until generated from the inspections page.
 *
 * @return array{inspection: Inspection, reported: bool}
 */
class GenerateRefundInspectionSummary extends Service
{
    public function __construct(
        private CreateInspection $createInspection,
        private GenerateInspectionReport $generateReport,
    ) {}

    /**
     * @return array{inspection: Inspection, reported: bool}
     */
    public function handle(DepositRefund $refund, User $actor): array
    {
        $refund->loadMissing(['lease.property', 'lease.unit', 'deductions.media']);

        abort_unless($refund->lease !== null && $refund->lease->property !== null, 422, 'The refund needs a property to inspect.');
        abort_unless($refund->lease->unit_id !== null, 422, 'The refund needs a unit to inspect.');
        abort_unless($refund->deductions->isNotEmpty(), 422, 'Add photo deductions first.');

        $photos = $refund->deductions
            ->flatMap(fn ($deduction) => $deduction->getMedia('photos'))
            ->filter()
            ->values();

        abort_if($photos->isEmpty(), 422, 'Add photo deductions first.');

        return $this->transaction(function () use ($refund, $actor, $photos): array {
            $property = $refund->lease->property;

            $inspection = $this->createInspection->handle(
                $property,
                $actor,
                [
                    'title' => "Refund inspection — {$property->name}",
                    'inspection_date' => today()->toDateString(),
                    'notes' => "Generated from deposit refund #{$refund->id} deduction photos.",
                    'unit_id' => $refund->lease->unit_id,
                ],
            );

            foreach ($photos as $photo) {
                $inspection->addMediaFromStream($photo->stream())->usingFileName($photo->file_name)->toMediaCollection('photos');
            }

            $reported = false;

            try {
                $this->generateReport->handle($inspection->fresh(), $actor);
                $reported = true;
            } catch (\RuntimeException $exception) {
                // AI is assistive here, never a gate: missing credentials
                // (or a flaky provider) still leave a valid inspection with
                // the photos, and the report generates later from the
                // inspections module.
                Log::warning('Refund inspection summary skipped AI report.', [
                    'refund_id' => $refund->id,
                    'inspection_id' => $inspection->id,
                    'error' => $exception->getMessage(),
                ]);
            }

            $refund->forceFill(['inspection_id' => $inspection->id]);
            $this->save($refund);

            return ['inspection' => $inspection->fresh(), 'reported' => $reported];
        });
    }
}
