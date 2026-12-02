<?php

namespace App\Models;

use App\Enums\OrganizationStatus;
use App\Support\Search;
use App\Support\StorageLayout;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $tenant_id
 * @property string $name
 * @property string $slug
 * @property string|null $email
 * @property string|null $phone
 * @property OrganizationStatus $status
 * @property int|null $plan_id
 * @property array|null $settings
 * @property CarbonImmutable|null $trial_ends_at
 * @property CarbonImmutable|null $subscription_ends_at
 * @property CarbonImmutable|null $plan_confirmed_at
 * @property int|null $created_by
 */
class Organization extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'slug',
        'email',
        'phone',
        'status',
        'plan_id',
        'settings',
        'trial_ends_at',
        'subscription_ends_at',
        'plan_confirmed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'status' => OrganizationStatus::class,
            'trial_ends_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
            'plan_confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Every new organization gets its document folder skeleton on the
        // configured disk (local in development, S3 in production).
        static::created(function (Organization $organization): void {
            StorageLayout::bootstrapOrganization($organization);
        });
    }

    public const MODE_SIMPLE = 'simple';

    public const MODE_PRO = 'pro';

    /**
     * Whether staff logins to this organization require confirmed
     * two-factor authentication. Stored in the schemaless settings
     * array so the policy needs no migration to adopt.
     */
    public function requiresStaffTwoFactor(): bool
    {
        return (bool) ($this->settings['require_staff_two_factor'] ?? false);
    }

    /**
     * Amount above which a logged expense waits for approval instead of
     * releasing immediately. Null means no threshold: everything releases
     * on log, preserving the pre-approval behavior for organizations
     * that never set one. Decimal string, 2dp.
     */
    public function expenseApprovalThreshold(): ?string
    {
        $threshold = $this->settings['expense_approval_threshold'] ?? null;

        if ($threshold === null || $threshold === '') {
            return null;
        }

        return number_format((float) $threshold, 2, '.', '');
    }

    /**
     * Amount above which a deposit refund's net payout needs two distinct
     * approvers instead of one. Null means single approval, as before.
     * Decimal string, 2dp.
     */
    public function depositApprovalThreshold(): ?string
    {
        $threshold = $this->settings['deposit_approval_threshold'] ?? null;

        if ($threshold === null || $threshold === '') {
            return null;
        }

        return number_format((float) $threshold, 2, '.', '');
    }

    /**
     * Whether this organization runs the full six-state refund workflow
     * (acknowledge → inspect → review → decide). Simple orgs settle in one
     * sitting: deposit minus photo deductions equals the payout. Defaults
     * off under 50 units; an explicit setting always wins.
     */
    public function formalRefundFlow(?int $unitCount = null): bool
    {
        if (array_key_exists('formal_refund_flow', $this->settings ?? [])) {
            return (bool) $this->settings['formal_refund_flow'];
        }

        return $unitCount !== null && $unitCount >= 50;
    }

    /**
     * The interface lens for this organization: `simple` hides advanced
     * modules from the sidebar for landlords who need four actions, `pro`
     * shows everything. Existing organizations predate the question and
     * default to the full view so nothing disappears on upgrade.
     */
    public function mode(): string
    {
        return $this->settings['mode'] ?? self::MODE_PRO;
    }

    public function isSimpleMode(): bool
    {
        return $this->mode() === self::MODE_SIMPLE;
    }

    /**
     * Whether this organization sees the rebuilt Simple workspace.
     *
     * Defaults on for Simple organizations so the lens ships without an
     * admin toggle; setting `settings.simple_v2` to false is the rollback
     * path while the workspace is piloted. Pro is never affected.
     */
    public function usesSimpleV2(): bool
    {
        if (! $this->isSimpleMode()) {
            return false;
        }

        return (bool) ($this->settings['simple_v2'] ?? true);
    }

    /**
     * Whether a simple-mode organization has outgrown the simple lens:
     * more than one asset, any staff, or more than ten units. Dismissable
     * per organization; the lens itself never blocks a route.
     */
    public function suggestsProMode(): bool
    {
        if (! $this->isSimpleMode() || ($this->settings['mode_suggestion_dismissed'] ?? false)) {
            return false;
        }

        if ($this->properties()->count() + $this->landParcels()->count() > 1) {
            return true;
        }

        if ($this->users()->wherePivot('is_owner', false)->wherePivot('status', 'active')->exists()) {
            return true;
        }

        return Unit::whereIn('property_id', $this->properties()->select('properties.id'))->count() > 10;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * Whether the attached paid plan is currently usable: inside the
     * one-month free trial or inside a paid subscription period.
     */
    public function onTrial(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isFuture();
    }

    public function hasActiveSubscription(): bool
    {
        return $this->subscription_ends_at !== null && $this->subscription_ends_at->isFuture();
    }

    public function hasPaidAccess(): bool
    {
        return $this->plan !== null && $this->plan->price > 0
            && ($this->onTrial() || $this->hasActiveSubscription());
    }

    /**
     * The plan whose limits apply right now: the attached paid plan while
     * trial or subscription is active, otherwise the free tier. Limit
     * enforcement must read this, never `plan` directly, or an expired
     * trial keeps paid limits.
     */
    public function effectivePlan(): ?Plan
    {
        if ($this->hasPaidAccess()) {
            return $this->plan;
        }

        return Plan::free();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The single owner, eager-loadable.
     *
     * Exists so a list can show or hide an "impersonate" control per row
     * without a query per row. `first()` on a relation returns null when the
     * organization has no owner yet, which is a legitimate state.
     */
    public function owner(): BelongsToMany
    {
        return $this->users()->wherePivot('is_owner', true);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_user')
            ->using(OrganizationUser::class)
            ->withPivot('sub_role_id', 'is_owner', 'status')
            ->withTimestamps();
    }

    public function subRoles(): HasMany
    {
        return $this->hasMany(SubRole::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /**
     * The branch new assets land in when no branch is chosen. Every
     * organization has one (created at provisioning, backfilled for older
     * orgs), so callers never have to handle a branchless organization.
     */
    public function defaultBranch(): Branch
    {
        return $this->branches()->firstOrCreate(
            ['slug' => 'main'],
            ['name' => 'Main'],
        );
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function landParcels(): HasMany
    {
        return $this->hasMany(LandParcel::class);
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class);
    }

    public function mpesaSetting(): HasOne
    {
        return $this->hasOne(OrganizationMpesaSetting::class);
    }

    /**
     * How tenants pay this organization, set by the owner on the Billing
     * page. Shown on the tenant rentals page and appended to rent
     * reminders. All keys optional; an empty set means nothing configured.
     *
     * @return array{paybill_number: ?string, account_reference: ?string, till_number: ?string, notes: ?string}
     */
    public function paymentDetails(): array
    {
        $details = $this->settings['payment_details'] ?? [];

        return [
            'paybill_number' => $details['paybill_number'] ?? null,
            'account_reference' => $details['account_reference'] ?? null,
            'till_number' => $details['till_number'] ?? null,
            'notes' => $details['notes'] ?? null,
        ];
    }

    /**
     * One-line human summary of the payment details, or null when the
     * owner configured nothing.
     */
    public function paymentDetailsSummary(): ?string
    {
        $details = $this->paymentDetails();
        $parts = [];

        if ($details['paybill_number'] !== null && $details['paybill_number'] !== '') {
            $account = $details['account_reference'] !== null && $details['account_reference'] !== ''
                ? ", account {$details['account_reference']}"
                : '';

            $parts[] = "M-Pesa paybill {$details['paybill_number']}{$account}";
        }

        if ($details['till_number'] !== null && $details['till_number'] !== '') {
            $parts[] = "M-Pesa till {$details['till_number']}";
        }

        if ($details['notes'] !== null && $details['notes'] !== '') {
            $parts[] = $details['notes'];
        }

        return $parts === [] ? null : implode('. ', $parts);
    }

    public function occupants(): HasMany
    {
        return $this->hasMany(Occupant::class);
    }

    /**
     * The admin list predicate: search across name, slug and email, plus an
     * exact status match. Shared by the index and the CSV export so "export
     * all" can never disagree with the table.
     *
     * @param  array{search?: string, status?: string}  $filters
     */
    public function scopeFiltered(Builder $query, array $filters): Builder
    {
        return $query
            ->leftJoin('plans', 'plans.id', '=', 'organizations.plan_id')
            ->when(
                ($filters['search'] ?? '') !== '',
                // `when()` hands the *condition* to the callback, not the term,
                // so the term is closed over rather than taken as a parameter.
                fn (Builder $q) => Search::apply($q, $filters['search'], ['organizations.name', 'organizations.slug', 'organizations.email']),
            )
            ->when(
                ($filters['status'] ?? '') !== '',
                fn (Builder $q) => $q->where('organizations.status', $filters['status']),
            );
    }
}
