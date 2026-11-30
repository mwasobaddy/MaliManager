<?php

namespace App\Http\Requests\Tenant;

use App\Support\TenancyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Guards the per-property meters toggle: whether the advanced metered
 * engine (bulk grid, metered rates, export) shows, or the property
 * bills utilities the simple way. Landlord setup work.
 */
class UpdateMeteringRequest extends FormRequest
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
        return [
            'property_id' => [
                'required',
                'integer',
                Rule::exists('properties', 'id')->where(
                    fn ($query) => $query->where('organization_id', TenancyContext::organization()?->id),
                ),
            ],
            'has_meters' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('has_meters')) {
            $this->merge(['has_meters' => $this->boolean('has_meters')]);
        }
    }
}
