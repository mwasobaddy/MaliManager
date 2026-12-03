<?php

use App\Actions\AgreementTemplates\CreateDefaultAgreementTemplate;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Existing organizations keep their English default and gain the
     * shipped Kiswahili starter so an owner can switch language without
     * writing a template first.
     */
    public function up(): void
    {
        Organization::query()->orderBy('id')->chunkById(100, function ($organizations): void {
            foreach ($organizations as $organization) {
                $ownerId = DB::table('organization_user')
                    ->where('organization_id', $organization->id)
                    ->where('is_owner', true)
                    ->orderBy('id')
                    ->value('user_id');

                $owner = $ownerId !== null ? User::find($ownerId) : null;

                if ($owner === null) {
                    continue;
                }

                app(CreateDefaultAgreementTemplate::class)->ensureSwahiliForOrg($organization, $owner);
            }
        });
    }

    public function down(): void
    {
        // Data backfill — nothing to reverse.
    }
};
