<?php

namespace App\Http\Requests\Tenant;

use App\Enums\SubPermissionKey;
use App\Models\Property;
use App\Services\StaffService;
use App\Support\TenancyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStatementBrandingRequest extends FormRequest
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
            'target' => ['required', Rule::in(['organization', 'property'])],
            'property_id' => [
                'nullable',
                'required_if:target,property',
                'integer',
                Rule::exists('properties', 'id')->where('organization_id', $organizationId),
            ],
            'display_name' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'footer' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'remove_logo' => ['boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $organization = TenancyContext::organization();

            if ($organization === null || $this->input('target') !== 'property') {
                return;
            }

            $property = Property::query()
                ->where('organization_id', $organization->id)
                ->whereKey($this->integer('property_id'))
                ->first();

            if ($property === null) {
                return;
            }

            $user = $this->user();

            if ($user->isOwnerOf($organization)) {
                return;
            }

            $delegated = array_map('intval', app(StaffService::class)
                ->delegatedPropertyIds($user->membershipFor($organization)));

            if (! in_array($property->id, $delegated, true)) {
                $validator->errors()->add('property_id', 'You cannot change the letterhead for that property.');
            }
        });
    }
}
