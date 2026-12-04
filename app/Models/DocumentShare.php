<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One revocable, expiring public link to a receipt or agreement. The token
 * is the grant; revoking it kills the link immediately.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $created_by
 * @property string $token
 * @property string $kind
 * @property array<string, mixed>|null $meta
 * @property string $shareable_type
 * @property int $shareable_id
 * @property Carbon $expires_at
 * @property Carbon|null $revoked_at
 */
class DocumentShare extends Model
{
    protected $fillable = [
        'organization_id',
        'created_by',
        'token',
        'kind',
        'meta',
        'shareable_type',
        'shareable_id',
        'expires_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function shareable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
