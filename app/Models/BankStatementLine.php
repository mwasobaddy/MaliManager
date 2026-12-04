<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One imported bank/M-Pesa line, optionally matched to an owner payout.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $imported_by
 * @property string $source
 * @property Carbon $statement_date
 * @property string|null $description
 * @property string|null $reference
 * @property string $amount
 * @property string $currency
 * @property string $status
 * @property int|null $matched_payout_id
 * @property int $match_score
 */
class BankStatementLine extends Model
{
    public const STATUS_UNMATCHED = 'unmatched';

    public const STATUS_MATCHED = 'matched';

    public const STATUS_IGNORED = 'ignored';

    protected $fillable = [
        'organization_id',
        'imported_by',
        'source',
        'statement_date',
        'description',
        'reference',
        'amount',
        'currency',
        'status',
        'matched_payout_id',
        'match_score',
    ];

    protected function casts(): array
    {
        return [
            'statement_date' => 'date',
            'amount' => 'decimal:2',
            'match_score' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(OwnerPayout::class, 'matched_payout_id');
    }
}
