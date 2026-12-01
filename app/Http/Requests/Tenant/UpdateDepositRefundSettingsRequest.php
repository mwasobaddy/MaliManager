<?php

namespace App\Http\Requests\Tenant;

use App\Enums\SubPermissionKey;
use App\Support\TenancyContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Guards deposit-refund org settings: the two-person threshold and the
 * formal six-state workflow toggle. Null clears a threshold.
 */
class UpdateDepositRefundSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organization = TenancyContext::organization();

        return $organization !== null && ($this->user()->isOwnerOf($organization)
            || $this->user()->hasSubPermission($organization, SubPermissionKey::DepositManage));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'approval_threshold' => ['nullable', 'numeric', 'min:0'],
            'formal_refund_flow' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('formal_refund_flow')) {
            $this->merge(['formal_refund_flow' => $this->boolean('formal_refund_flow')]);
        }
    }
}
