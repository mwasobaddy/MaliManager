<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Partner API keys for the versioned listings API. The plaintext token
 * is shown once at creation and never stored — lookups match the
 * SHA-256 hash. Quotas count per rolling day in `quota_used_since`.
 */
class ApiKey extends Model
{
    public const SCOPE_LISTINGS_READ = 'listings:read';

    public const SCOPES = [
        self::SCOPE_LISTINGS_READ,
    ];

    protected $fillable = [
        'user_id',
        'name',
        'prefix',
        'token_hash',
        'scopes',
        'quota_per_day',
        'quota_used',
        'quota_used_since',
        'last_used_at',
        'expires_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'quota_used_since' => 'datetime',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isUsable(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        return $this->expires_at === null || $this->expires_at->isFuture();
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    /**
     * Daily quota bookkeeping: rolls the window forward, then reports
     * whether this request fits inside it.
     */
    public function allowsRequest(): bool
    {
        if ($this->quota_used_since === null || $this->quota_used_since->isBefore(now()->subDay())) {
            $this->forceFill(['quota_used' => 0, 'quota_used_since' => now()])->save();
        }

        return $this->quota_used < $this->quota_per_day;
    }

    public function recordUse(): void
    {
        $this->forceFill([
            'quota_used' => $this->quota_used + 1,
            'last_used_at' => now(),
        ])->save();
    }

    public function resetsAt(): CarbonInterface
    {
        return ($this->quota_used_since ?? now())->copy()->addDay();
    }
}
