<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Organization;
use App\Models\Property;
use App\Support\StorageLayout;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Reusable owner-statement PDFs. One file per property and month, built on
 * first use and shared by every email recipient and retry.
 */
class OwnerStatementPdfStore extends Service
{
    public function __construct(
        private OwnerStatementService $statements,
        private CombinedOwnerStatementService $combined,
    ) {}

    public function path(Organization $organization, Property $property, int $year, int $month, bool $refresh = false): string
    {
        $path = $this->pathFor($organization, $property, $year, $month);
        $disk = Storage::disk(StorageLayout::disk());

        if (! $refresh && $disk->exists($path)) {
            return $path;
        }

        Cache::lock('owner-statement-pdf:'.$path, 30)->block(15, function () use ($organization, $property, $year, $month, $path, $disk, $refresh): void {
            if (! $refresh && $disk->exists($path)) {
                return;
            }

            $statement = $this->statements->forProperty($organization, $property, $year, $month, true);
            $pdf = Pdf::loadView('documents.owner-statement-pdf', $statement)->output();
            $disk->put($path, $pdf);
        });

        return $path;
    }

    public function pathFor(Organization $organization, Property $property, int $year, int $month): string
    {
        return 'owner-statements/'.$organization->id.'/'.$property->id.'-'.$year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT).'.pdf';
    }

    public function combinedPath(Organization $organization, int $year, int $month, bool $refresh = false): string
    {
        $path = 'owner-statements/'.$organization->id.'/combined-'.$year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT).'.pdf';
        $disk = Storage::disk(StorageLayout::disk());

        if (! $refresh && $disk->exists($path)) {
            return $path;
        }

        Cache::lock('owner-statement-pdf:'.$path, 30)->block(15, function () use ($organization, $year, $month, $path, $disk, $refresh): void {
            if (! $refresh && $disk->exists($path)) {
                return;
            }

            $statement = $this->combined->forOrganization($organization, $year, $month, [], true);
            $pdf = Pdf::loadView('documents.owner-statement-combined-pdf', $statement)->output();
            $disk->put($path, $pdf);
        });

        return $path;
    }

    public function contents(string $path): string
    {
        return (string) Storage::disk(StorageLayout::disk())->get($path);
    }

    public function forget(Organization $organization, Property $property, int $year, int $month): void
    {
        Storage::disk(StorageLayout::disk())->delete($this->pathFor($organization, $property, $year, $month));
    }

    public function forgetMonth(Organization $organization, int $year, int $month): void
    {
        $suffix = '-'.$year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT).'.pdf';
        $disk = Storage::disk(StorageLayout::disk());

        foreach ($disk->files('owner-statements/'.$organization->id) as $file) {
            if (str_ends_with($file, $suffix)) {
                $disk->delete($file);
            }
        }
    }
}
