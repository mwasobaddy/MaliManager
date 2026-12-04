<?php

namespace App\Http\Requests\Tenant;

use App\Enums\SubPermissionKey;
use App\Models\Property;
use App\Services\OwnerRecipientService;
use App\Services\StaffService;
use App\Support\TenancyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOwnerRecipientsRequest extends FormRequest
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
            'recipients' => ['nullable', 'string', 'max:2000'],
            'management_fee_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'management_fee_fixed' => ['nullable', 'numeric', 'min:0'],
            'management_fee_vat_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'management_fee_minimum' => ['nullable', 'numeric', 'min:0'],
            'management_fee_from' => ['nullable', 'date'],
            'management_fee_until' => ['nullable', 'date', 'after_or_equal:management_fee_from'],
            'reserve_currency' => ['nullable', 'string', 'size:3'],
            'owner_reserve' => ['nullable', 'numeric', 'min:0'],
            'owner_opening_balance' => ['nullable', 'numeric'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $lines = app(OwnerRecipientService::class)->parse((string) $this->input('recipients', ''));

            foreach ($lines as $line) {
                if (str_contains($line, '@')) {
                    if (! filter_var($line, FILTER_VALIDATE_EMAIL)) {
                        $validator->errors()->add('recipients', '“'.$line.'” is not a valid email address.');

                        return;
                    }

                    continue;
                }

                if (preg_match('/^\+?[0-9][0-9\s\-]{6,19}$/', $line) !== 1) {
                    $validator->errors()->add('recipients', '“'.$line.'” is not a valid phone number.');

                    return;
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
                $validator->errors()->add('property_id', 'You cannot change recipients for that property.');
            }
        });
    }
}
