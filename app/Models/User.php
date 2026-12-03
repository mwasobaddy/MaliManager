<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\PlatformRole;
use App\Enums\SubPermissionKey;
use App\Support\PhoneNumber;
use App\Support\Search;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property int|null $person_id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $notification_channel
 * @property string $locale
 * @property string $status
 * @property string|null $provider
 * @property string|null $provider_id
 * @property Carbon|null $onboarded_at
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'phone', 'notification_channel', 'locale', 'password', 'person_id', 'status', 'provider', 'provider_id', 'onboarded_at', 'created_by'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'onboarded_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'notification_preferences' => 'array',
        ];
    }

    /**
     * Phone numbers are stored canonical (E.164) no matter how they were
     * typed, so login and person matching can compare exactly instead of
     * guessing at formats. Unparseable input is kept as-is for validation
     * to reject.
     */
    protected function phone(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): mixed => is_string($value) && $value !== ''
                ? (PhoneNumber::normalize($value) ?? $value)
                : $value,
        );
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function savedSearches(): HasMany
    {
        return $this->hasMany(SavedSearch::class);
    }

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'organization_user')
            ->using(OrganizationUser::class)
            ->withPivot('sub_role_id', 'is_owner', 'status')
            ->withTimestamps();
    }

    /**
     * Ownership answers already given this request, keyed by organization
     * id. Row-level gates (`DeletionTier::allows`) ask per row, so without
     * this an 18-row table repeats the same EXISTS query 18 times. The
     * instance is request-scoped, so nothing survives into the next request.
     *
     * @var array<int, bool>
     */
    private array $ownershipMemo = [];

    /**
     * Whether billing and rent reminders reach this user by SMS rather
     * than email. Chosen during onboarding, editable in settings.
     */
    public function prefersSms(): bool
    {
        return $this->notification_channel === 'sms';
    }

    /**
     * Channel for one event: an explicit per-event preference wins,
     * otherwise the global channel applies. Unknown values fall back
     * to the global channel so a stale preference never silences anyone.
     */
    public function channelFor(string $event): string
    {
        $preference = ($this->notification_preferences ?? [])[$event] ?? 'auto';

        if (in_array($preference, ['mail', 'sms'], true)) {
            return $preference === 'sms' ? 'sms' : 'mail';
        }

        return $this->prefersSms() ? 'sms' : 'mail';
    }

    /**
     * Whether the user is the owner of the given organization.
     */
    public function isOwnerOf(Organization $organization): bool
    {
        return $this->ownershipMemo[$organization->id]
            ??= $this->organizations()
                ->where('organizations.id', $organization->id)
                ->wherePivot('is_owner', true)
                ->exists();
    }

    /**
     * The membership pivot for a user in an organization, if any.
     */
    public function membershipFor(Organization $organization): ?OrganizationUser
    {
        return OrganizationUser::where('organization_id', $organization->id)
            ->where('user_id', $this->id)
            ->first();
    }

    /**
     * The organization the user works for as staff (non-owner member
     * with a sub-role), if any.
     */
    public function staffOrganization(): ?Organization
    {
        return $this->organizations()
            ->wherePivot('is_owner', false)
            ->wherePivotNotNull('sub_role_id')
            ->first();
    }

    public function isOnboarded(): bool
    {
        return $this->onboarded_at !== null;
    }

    public function markOnboarded(): void
    {
        $this->onboarded_at = now();
        $this->save();
    }

    /**
     * Whether the user holds the platform-wide admin role (god access).
     */
    public function isPlatformAdmin(): bool
    {
        return $this->hasRole(PlatformRole::Admin->value);
    }

    /**
     * Whether the user has a given sub-permission inside an organization.
     * Owners and platform admins bypass sub-permission checks.
     */
    public function hasSubPermission(Organization $organization, SubPermissionKey $key): bool
    {
        if ($this->isPlatformAdmin()) {
            return true;
        }

        $membership = $this->organizations()
            ->where('organizations.id', $organization->id)
            ->withPivot('is_owner', 'sub_role_id')
            ->first();

        if (! $membership) {
            return false;
        }

        if ((bool) $membership->pivot->is_owner) {
            return true;
        }

        if (! $membership->pivot->sub_role_id) {
            return false;
        }

        return SubRole::whereKey($membership->pivot->sub_role_id)
            ->whereHas('subPermissions', fn ($query) => $query->where('key', $key->value))
            ->exists();
    }

    /**
     * The admin list predicate: search across name, email and phone, plus an
     * exact status and role name. Shared by the index and the CSV export.
     *
     * @param  array{search?: string, status?: string, role?: string}  $filters
     */
    public function scopeFiltered(Builder $query, array $filters): Builder
    {
        return $query
            ->when(
                ($filters['search'] ?? '') !== '',
                fn (Builder $q) => Search::apply($q, $filters['search'], ['name', 'email', 'phone']),
            )
            ->when(
                ($filters['status'] ?? '') !== '',
                fn (Builder $q) => $q->where('status', $filters['status']),
            )
            ->when(
                ($filters['role'] ?? '') !== '',
                fn (Builder $q) => $q->whereHas('roles', fn (Builder $role) => $role->where('name', $filters['role'])),
            );
    }
}
