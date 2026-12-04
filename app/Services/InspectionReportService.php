<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Inspection;
use App\Models\Lease;
use Illuminate\Support\Facades\Storage;

/**
 * Presentation data for an inspection report: letterhead, property,
 * structured report, tenant/inspector names and optional photo data URIs
 * for the PDF appendix.
 */
class InspectionReportService extends Service
{
    public function __construct(private StatementBrandingService $branding) {}

    /**
     * @return array<string, mixed>
     */
    public function payload(Inspection $inspection, bool $withPdfBranding = false, bool $withPhotoData = false): array
    {
        $inspection->loadMissing(['property.organization', 'unit', 'creator']);

        $property = $inspection->property;
        $organization = $property?->organization;
        $tenant = Lease::query()
            ->where('unit_id', $inspection->unit_id)
            ->where('status', 'active')
            ->with('person:id,first_name,last_name')
            ->latest('id')
            ->first()
            ?->person?->full_name;

        $photos = $inspection->getMedia('photos')
            ->map(function ($media) use ($withPhotoData): array {
                return [
                    'name' => $media->file_name,
                    'url' => $media->getUrl(),
                    'data_uri' => $withPhotoData ? $this->dataUri($media) : null,
                ];
            })
            ->values()
            ->all();

        return [
            'branding' => $organization !== null && $property !== null
                ? $this->branding->forProperty($organization, $property, $withPdfBranding)
                : null,
            'property' => $property?->only('id', 'name', 'address', 'city'),
            'inspection' => [
                'id' => $inspection->id,
                'title' => $inspection->title,
                'unit_name' => $inspection->unit?->name,
                'inspection_date' => $inspection->inspection_date?->toDateString(),
                'notes' => $inspection->notes,
                'report_generated_at' => $inspection->report_generated_at?->toDateTimeString(),
                'report' => $inspection->ai_report,
                'inspector' => $inspection->creator?->name,
                'tenant' => $tenant,
            ],
            'photos' => $photos,
        ];
    }

    private function dataUri($media): ?string
    {
        try {
            $path = $media->getPath();
            $contents = is_file($path)
                ? file_get_contents($path)
                : Storage::disk($media->disk)->get($media->getPathRelativeToRoot());

            if ($contents === false || $contents === null) {
                return null;
            }

            return 'data:'.($media->mime_type ?: 'image/jpeg').';base64,'.base64_encode($contents);
        } catch (\Throwable) {
            return null;
        }
    }
}
