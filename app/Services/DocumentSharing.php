<?php

namespace App\Services;

use App\Models\DocumentShare;
use App\Models\Inspection;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Creates (or reuses) the one active public link for a receipt, agreement
 * or statement. Revocation is immediate: a new link is a new token.
 */
class DocumentSharing extends Service
{
    public const EXPIRES_DAYS = 7;

    /**
     * @param  array<string, mixed>  $meta
     */
    public function for(Payment|Lease|Property|Organization|Inspection $document, ?User $actor = null, ?string $kind = null, array $meta = []): DocumentShare
    {
        $kind ??= match (true) {
            $document instanceof Payment => 'receipt',
            $document instanceof Property => 'owner_statement',
            $document instanceof Organization => 'owner_statement_combined',
            $document instanceof Inspection => 'inspection_report',
            default => 'agreement',
        };

        $organizationId = $document instanceof Organization ? $document->id : $document->organization_id;

        $existing = DocumentShare::query()
            ->where('organization_id', $organizationId)
            ->where('shareable_type', $document::class)
            ->where('shareable_id', $document->id)
            ->where('kind', $kind)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->get()
            ->first(fn (DocumentShare $share): bool => $this->matchesMeta($share, $meta));

        if ($existing instanceof DocumentShare) {
            return $existing;
        }

        return $this->save(new DocumentShare([
            'organization_id' => $organizationId,
            'created_by' => $actor?->id,
            'token' => Str::random(48),
            'kind' => $kind,
            'meta' => $meta === [] ? null : $meta,
            'shareable_type' => $document::class,
            'shareable_id' => $document->id,
            'expires_at' => now()->addDays(self::EXPIRES_DAYS),
        ]));
    }

    public function forStatement(Lease $lease, int $year, int $month, ?User $actor = null): DocumentShare
    {
        return $this->for($lease, $actor, 'statement', [
            'year' => $year,
            'month' => $month,
        ]);
    }

    public function forOwnerStatement(Property $property, int $year, int $month, ?User $actor = null): DocumentShare
    {
        return $this->for($property, $actor, 'owner_statement', [
            'year' => $year,
            'month' => $month,
        ]);
    }

    public function forOwnerStatementCombined(Organization $organization, int $year, int $month, ?User $actor = null): DocumentShare
    {
        return $this->for($organization, $actor, 'owner_statement_combined', [
            'year' => $year,
            'month' => $month,
        ]);
    }

    public function forInspectionReport(Inspection $inspection, ?User $actor = null): DocumentShare
    {
        return $this->for($inspection, $actor, 'inspection_report');
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function matchesMeta(DocumentShare $share, array $meta): bool
    {
        foreach ($meta as $key => $value) {
            if ((string) ($share->meta[$key] ?? '') !== (string) $value) {
                return false;
            }
        }

        return true;
    }

    public function url(DocumentShare $share): string
    {
        return route('shared.documents.show', $share->token);
    }

    public function pdfUrl(DocumentShare $share): string
    {
        return route('shared.documents.pdf', $share->token);
    }

    public function revoke(DocumentShare $share): DocumentShare
    {
        $share->forceFill(['revoked_at' => now()]);

        return $this->save($share);
    }

    /**
     * @return array{share: DocumentShare, url: string, pdf_url: string}
     */
    public function payload(DocumentShare $share): array
    {
        return [
            'share' => $share,
            'url' => $this->url($share),
            'pdf_url' => $this->pdfUrl($share),
        ];
    }
}
