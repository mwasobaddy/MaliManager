<?php

declare(strict_types=1);

namespace App\Actions\MoveOut;

use App\Data\MoveOut\SubmitMoveOutNoticeData;
use App\Enums\MoveOutNoticeStatus;
use App\Models\Lease;
use App\Models\MoveOutNotice;
use App\Models\Organization;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Service;

/**
 * Files a tenant's 30-day move-out notice. One open notice per lease:
 * a second one while the first is still pending would fork the
 * move-out date the landlord plans around.
 */
class SubmitMoveOutNotice extends Service
{
    public function __construct(private NotificationService $notifications) {}

    public function handle(User $actor, Lease $lease, SubmitMoveOutNoticeData $data): MoveOutNotice
    {
        abort_unless($lease->organization_id === $data->organizationId, 404);
        abort_unless($lease->isActive(), 422, 'Only an active lease can receive a move-out notice.');

        abort_if(
            MoveOutNotice::query()
                ->where('lease_id', $lease->id)
                ->where('status', MoveOutNoticeStatus::Pending->value)
                ->exists(),
            422,
            'This lease already has a pending move-out notice.'
        );

        return $this->transaction(function () use ($actor, $lease, $data): MoveOutNotice {
            $notice = new MoveOutNotice([
                'organization_id' => $data->organizationId,
                'lease_id' => $lease->id,
                'requested_by' => $actor->id,
                'move_out_date' => $data->moveOutDate,
                'status' => MoveOutNoticeStatus::Pending,
                'note' => $data->note,
            ]);

            $this->save($notice);

            $organization = Organization::find($data->organizationId);

            if ($organization !== null) {
                $unit = $lease->unit?->name ?? "unit #{$lease->unit_id}";
                $property = $lease->property?->name ?? 'the property';

                $this->notifications->notifyOwnersFor(
                    $organization,
                    fn (string $locale): array => [
                        __('simple.tenant.move_out_owner_subject', ['unit' => $unit], $locale),
                        __('simple.tenant.move_out_owner_body', [
                            'name' => $actor->name,
                            'unit' => $unit,
                            'property' => $property,
                            'date' => $notice->move_out_date->toDateString(),
                        ], $locale),
                    ],
                );

                $locale = $this->notifications->normalizeLocale($actor->locale);
                $this->notifications->sendOperationalNotice(
                    $actor,
                    __('simple.tenant.move_out_submitted_subject', ['unit' => $unit], $locale),
                    __('simple.tenant.move_out_submitted_body', [
                        'unit' => $unit,
                        'date' => $notice->move_out_date->toDateString(),
                    ], $locale),
                    route('searcher.rentals'),
                );
            }

            return $notice->refresh();
        });
    }
}
