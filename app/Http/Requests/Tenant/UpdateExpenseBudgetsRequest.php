<?php

namespace App\Http\Requests\Tenant;

use App\Models\Property;
use App\Support\TenancyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Guards per-property monthly budgets. Unknown properties and cross-org
 * ids are rejected; a null budget clears the property back to untracked.
 */
class UpdateExpenseBudgetsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $organizationId = TenancyContext::organization()?->id;

        return [
            'budgets' => ['required', 'array'],
            'budgets.*.property_id' => [
                'required',
                'integer',
                Rule::exists('properties', 'id')->where(fn ($query) => $query->where('organization_id', $organizationId)),
            ],
            'budgets.*.monthly_budget' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<int, array{property_id: int, monthly_budget: string|null}>
     */
    public function budgets(): array
    {
        return collect($this->validated()['budgets'] ?? [])
            ->map(fn (array $row): array => [
                'property_id' => (int) $row['property_id'],
                'monthly_budget' => $row['monthly_budget'] === null
                    ? null
                    : number_format((float) $row['monthly_budget'], 2, '.', ''),
            ])
            ->all();
    }
}
