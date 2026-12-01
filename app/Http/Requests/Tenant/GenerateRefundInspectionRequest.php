<?php

namespace App\Http\Requests\Tenant;

use App\Models\DepositRefund;
use App\Services\StaffService;
use App\Support\TenancyContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Guards the AI inspection summary for a refund. Same bar as adding
 * deductions: the inspector documents, the reviewer approves.
 */
class GenerateRefundInspectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var DepositRefund|null $refund */
        $refund = $this->route('refund');

        if ($refund === null || $refund->organization_id !== TenancyContext::organization()?->id) {
            return false;
        }

        return $this->user()->isOwnerOf(TenancyContext::organization())
            || in_array(
                $refund->lease?->property_id,
                app(StaffService::class)->delegatedPropertyIds($this->user()->membershipFor(TenancyContext::organization())),
                true
            );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
