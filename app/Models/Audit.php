<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;

/**
 * Tenant-scoped audit record. Extends the spatie Activity model and adds
 * the columns we use for an organization "action log": a tenant id for
 * scoping, plus the request ip/user-agent for security context.
 *
 * Append-only: updates and deletes are refused at the model level, and
 * each row chains to the previous row's hash, so editing history (or
 * dropping a row) breaks the chain. Verify with `audit:verify-chain`.
 */
class Audit extends Activity
{
    protected $fillable = [
        'tenant_id',
        'log_name',
        'description',
        'subject_type',
        'subject_id',
        'event',
        'causer_type',
        'causer_id',
        'attribute_changes',
        'properties',
        'ip_address',
        'user_agent',
        'hash',
        'prev_hash',
    ];

    protected static function booted(): void
    {
        // Append-only: history is evidence, never a draft.
        static::updating(fn (Audit $audit): bool => false);
        static::deleting(fn (Audit $audit): bool => false);

        static::creating(function (Audit $audit): void {
            $audit->prev_hash = static::query()->orderByDesc('id')->value('hash') ?? str_repeat('0', 64);
            $audit->hash = static::hashFor($audit);
        });
    }

    /**
     * The tamper-evident fingerprint for a row: every material field plus
     * the previous row's hash, so any edit or removal breaks the link.
     * Timestamps stay out: they are assigned after the `creating` hook,
     * so hashing them would break every row on read-back.
     */
    public static function hashFor(Audit $audit): string
    {
        return hash('sha256', implode('|', [
            (string) $audit->prev_hash,
            (string) $audit->tenant_id,
            (string) $audit->log_name,
            (string) $audit->event,
            (string) $audit->description,
            (string) $audit->subject_type,
            (string) $audit->subject_id,
            (string) $audit->causer_type,
            (string) $audit->causer_id,
        ]));
    }

    /**
     * Verify the whole chain (or one tenant's slice): every row's stored
     * hash must recompute, and every link must point at its predecessor.
     *
     * @return list<string> human-readable breaks, empty when intact.
     */
    public static function verifyChain(?string $tenantId = null): array
    {
        $breaks = [];
        $previous = str_repeat('0', 64);

        $rows = static::query()
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->orderBy('id')
            ->get(['id', 'tenant_id', 'log_name', 'event', 'description', 'subject_type', 'subject_id', 'causer_type', 'causer_id', 'created_at', 'hash', 'prev_hash']);

        foreach ($rows as $row) {
            $recomputed = static::hashFor($row);

            if (! hash_equals((string) $row->hash, $recomputed)) {
                $breaks[] = "Row #{$row->id}: content hash mismatch.";
            }

            if ($tenantId === null && $row->prev_hash !== $previous) {
                $breaks[] = "Row #{$row->id}: chain link broken.";
            }

            $previous = (string) $row->hash;
        }

        return $breaks;
    }

    protected function casts(): array
    {
        return [
            'attribute_changes' => 'array',
            'properties' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Scope activities to a single organization's tenancy. A null tenant
     * id is a no-op so admin views can list every organization's records.
     */
    public function scopeForTenant(Builder $query, ?string $tenantId): Builder
    {
        if ($tenantId === null) {
            return $query;
        }

        return $query->where('tenant_id', $tenantId);
    }
}
