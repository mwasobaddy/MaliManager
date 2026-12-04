<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Inspection;
use App\Support\StorageLayout;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * One cached inspection-report PDF per inspection, invalidated when the
 * report or acknowledgement changes.
 */
class InspectionReportPdfStore extends Service
{
    public function __construct(private InspectionReportService $reports) {}

    public function path(Inspection $inspection, bool $refresh = false): string
    {
        $path = 'inspection-reports/'.$inspection->organization_id.'/'.$inspection->id.'.pdf';
        $disk = Storage::disk(StorageLayout::disk());

        if (! $refresh && $disk->exists($path)) {
            return $path;
        }

        Cache::lock('inspection-report-pdf:'.$path, 30)->block(15, function () use ($inspection, $path, $disk, $refresh): void {
            if (! $refresh && $disk->exists($path)) {
                return;
            }

            $pdf = Pdf::loadView(
                'documents.inspection-report-pdf',
                $this->reports->payload($inspection, true, true),
            )->output();
            $disk->put($path, $pdf);
        });

        return $path;
    }

    public function contents(string $path): string
    {
        return (string) Storage::disk(StorageLayout::disk())->get($path);
    }

    public function forget(Inspection $inspection): void
    {
        Storage::disk(StorageLayout::disk())->delete(
            'inspection-reports/'.$inspection->organization_id.'/'.$inspection->id.'.pdf',
        );
    }
}
