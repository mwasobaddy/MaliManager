<?php

namespace App\Actions\Enterprise;

use App\Mail\OperationalNoticeMail;
use App\Models\EnterpriseInquiry;
use App\Models\Organization;
use App\Models\User;
use App\Services\Service;
use Illuminate\Support\Facades\Mail;

/**
 * Enterprise is a concierge tier: instead of one-tap checkout the owner
 * asks for a call and ops provisions the isolated database and custom
 * domain by hand (see tenant:provision). The inquiry is the paper trail;
 * every platform admin gets the callback request by email.
 */
class RequestEnterpriseCall extends Service
{
    /**
     * @return array{inquiry: EnterpriseInquiry, admins_notified: int}
     */
    public function handle(Organization $organization, ?User $user, ?string $phone, ?string $notes): array
    {
        $inquiry = null;

        $this->transaction(function () use ($organization, $user, $phone, $notes, &$inquiry): void {
            $inquiry = new EnterpriseInquiry([
                'organization_id' => $organization->id,
                'user_id' => $user?->id,
                'phone' => $phone,
                'notes' => $notes,
                'status' => EnterpriseInquiry::STATUS_NEW,
            ]);
            $this->save($inquiry);
        });

        $admins = User::role('admin')->where('status', 'active')->get(['id', 'name', 'email']);
        $notified = 0;

        foreach ($admins as $admin) {
            try {
                Mail::to($admin->email)->send(new OperationalNoticeMail(
                    "Enterprise callback requested — {$organization->name}",
                    trim(($user?->name ?? 'An owner')." of {$organization->name} asked for an enterprise call.".($phone ? " Reach them at {$phone}." : '').($notes ? " Notes: {$notes}" : ''))
                ));
                $notified++;
            } catch (\Throwable $exception) {
                logger()->warning('Enterprise inquiry admin notice failed.', [
                    'organization_id' => $organization->id,
                    'admin_id' => $admin->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return ['inquiry' => $inquiry, 'admins_notified' => $notified];
    }
}
