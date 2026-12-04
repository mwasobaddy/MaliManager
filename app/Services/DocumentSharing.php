<?php

namespace App\Services;

use App\Models\DocumentShare;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Creates (or reuses) the one active public link for a receipt or agreement.
 * Revocation is immediate: a new link is a new token.
 */
class DocumentSharing extends Service
{
    public const EXPIRES_DAYS = 7;

    public function for(Payment|Lease $document, ?User $actor = null): DocumentShare
    {
        $existing = DocumentShare::query()
            ->where('organization_id', $document->organization_id)
            ->where('shareable_type', $document::class)
            ->where('shareable_id', $document->id)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if ($existing instanceof DocumentShare) {
            return $existing;
        }

        return $this->save(new DocumentShare([
            'organization_id' => $document->organization_id,
            'created_by' => $actor?->id,
            'token' => Str::random(48),
            'shareable_type' => $document::class,
            'shareable_id' => $document->id,
            'expires_at' => now()->addDays(self::EXPIRES_DAYS),
        ]));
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
