<?php

namespace App\Http\Requests\Tenant;

use App\Enums\SubPermissionKey;
use App\Models\Property;
use App\Services\StaffService;
use App\Support\TenancyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOwnerFeeRulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organization = TenancyContext::organization();
        $user = $this->user();

        if ($organization === null || $user === null) {
            return false;
        }

        if ($user->isOwnerOf($organization)) {
            return true;
        }

        return $user->hasSubPermission($organization, SubPermissionKey::PropertyEdit);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $organizationId = TenancyContext::organization()?->id;

        return [
            'property_id' => [
                'required',
                'integer',
                Rule::exists('properties', 'id')->where('organization_id', $organizationId),
            ],
            'rules' => ['required', 'array', 'min:1', 'max:24'],
            'rules.*.from' => ['required', 'date'],
            'rules.*.until' => ['nullable', 'date'],
            'rules.*.currency' => ['nullable', 'string', 'size:3'],
            'rules.*.percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'rules.*.fixed' => ['required', 'numeric', 'min:0'],
            'rules.*.vat_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'rules.*.minimum' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $rules = array_values((array) $this->input('rules', []));

            foreach ($rules as $index => $rule) {
                $from = $rule['from'] ?? null;
                $until = $rule['until'] ?? null;

                if ($from !== null && $until !== null && $until < $from) {
                    $validator->errors()->add("rules.$index.until", 'The end date must be after the start date.');
                }
            }

            foreach ($rules as $index => $rule) {
                foreach ($rules as $otherIndex => $other) {
                    if ($index >= $otherIndex) {
                        continue;
                    }

                    $currency = filled($rule['currency'] ?? null) ? strtoupper((string) $rule['currency']) : null;
                    $otherCurrency = filled($other['currency'] ?? null) ? strtoupper((string) $other['currency']) : null;

                    if ($currency !== null && $otherCurrency !== null && $currency !== $otherCurrency) {
                        continue;
                    }

                    [$earlier, $later, $laterIndex] = ($rule['from'] ?? '') <= ($other['from'] ?? '')
                        ? [$rule, $other, $otherIndex]
                        : [$other, $rule, $index];

                    if (($earlier['until'] ?? null) === null || ($earlier['until'] ?? '') >= ($later['from'] ?? '')) {
                        $validator->errors()->add("rules.$laterIndex.from", 'Fee rules for the same currency cannot overlap.');
                    }
                }
            }

            $organization = TenancyContext::organization();
            $user = $this->user();

            if ($organization === null || $user === null || $user->isOwnerOf($organization)) {
                return;
            }

            $property = Property::query()
                ->where('organization_id', $organization->id)
                ->whereKey($this->integer('property_id'))
                ->first();

            if ($property === null) {
                return;
            }

            $delegated = array_map('intval', app(StaffService::class)
                ->delegatedPropertyIds($user->membershipFor($organization)));

            if (! in_array($property->id, $delegated, true)) {
                $validator->errors()->add('property_id', 'You cannot change fee rules for that property.');
            }
        });
    }
}
