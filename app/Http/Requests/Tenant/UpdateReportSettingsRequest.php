<?php

namespace App\Http\Requests\Tenant;

use App\Support\TenancyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Guards the reports settings: the board-pack cadence. Owners always;
 * staff need a report module key since the pack draws from those modules.
 */
class UpdateReportSettingsRequest extends FormRequest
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

        $membership = $user->membershipFor($organization);

        return $membership?->sub_role_id !== null && $membership->subRole
            ->subPermissions()
            ->pluck('key')
            ->intersect(['expense.manage', 'maintenance.manage', 'lease.manage', 'occupant.manage'])
            ->isNotEmpty();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'board_pack_frequency' => ['required', Rule::in(['off', 'weekly', 'monthly'])],
        ];
    }
}
