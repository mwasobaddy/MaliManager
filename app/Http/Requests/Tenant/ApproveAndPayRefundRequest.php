<?php

namespace App\Http\Requests\Tenant;

use App\Data\Deposits\MarkDepositRefundPaidData;
use App\Models\DepositRefund;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Guards the one-click settle: approve and pay a pending refund together.
 * The route gate (deposit.manage) authorizes; the action owns the
 * pending-only and second-approver rules.
 */
class ApproveAndPayRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var DepositRefund|null $refund */
        $refund = $this->route('refund');

        // Pay-level gate: one click settles, so approvers without the
        // money key must use the two-step path instead.
        return $refund !== null && $this->user()->can('pay', $refund);
    }

    public function toData(): MarkDepositRefundPaidData
    {
        return new MarkDepositRefundPaidData(
            reference: $this->filled('reference') ? trim((string) $this->input('reference')) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reference' => ['nullable', 'string', 'max:255'],
        ];
    }
}
