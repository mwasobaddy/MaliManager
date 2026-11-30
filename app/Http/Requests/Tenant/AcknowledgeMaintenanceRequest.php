<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Guards escalation acknowledgement. The route gate (maintenance.edit)
 * authorizes the triage action; the action owns the escalated-state rule.
 */
class AcknowledgeMaintenanceRequest extends FormRequest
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
        return [];
    }
}
