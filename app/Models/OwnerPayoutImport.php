<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payout CSV import: counts and row-level errors for the download.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $created_by
 * @property int $imported
 * @property int $duplicates
 * @property int $skipped
 * @property array<int, array{row: int, message: string}>|null $errors
 */
class OwnerPayoutImport extends Model
{
    protected $fillable = [
        'organization_id',
        'created_by',
        'imported',
        'duplicates',
        'skipped',
        'errors',
    ];

    protected function casts(): array
    {
        return [
            'imported' => 'integer',
            'duplicates' => 'integer',
            'skipped' => 'integer',
            'errors' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
