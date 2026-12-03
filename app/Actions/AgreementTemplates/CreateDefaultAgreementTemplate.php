<?php

namespace App\Actions\AgreementTemplates;

use App\Models\AgreementTemplate;
use App\Models\Organization;
use App\Models\User;
use App\Services\Service;

/**
 * The templates every organization starts with: a plain residential
 * agreement in English and in Kiswahili, using only tokens that always
 * resolve (names, dates, rent, billing clauses), so a quick-added tenant
 * prints a finished agreement with zero template decisions.
 */
class CreateDefaultAgreementTemplate extends Service
{
    public const NAME = 'Standard Residential Agreement';

    public const SWAHILI_NAME = 'Mkataba wa Kawaida wa Upangaji';

    public function handle(User $actor, Organization $organization, string $language = 'en'): AgreementTemplate
    {
        $language = $language === 'sw' ? 'sw' : 'en';

        return app(CreateAgreementTemplate::class)->handle(
            $actor,
            $organization->id,
            null,
            $language === 'sw' ? self::SWAHILI_NAME : self::NAME,
            $language === 'sw' ? self::swahiliBody() : self::body(),
            $language,
        );
    }

    /**
     * Idempotent: the org default is its oldest org-wide template, so an
     * org that already set up its library keeps its own default and only
     * orgs without one get the shipped copy.
     */
    public function ensureForOrg(Organization $organization, User $creator): AgreementTemplate
    {
        $existing = AgreementTemplate::query()
            ->where('organization_id', $organization->id)
            ->whereNull('property_id')
            ->orderBy('id')
            ->first();

        if ($existing instanceof AgreementTemplate) {
            return $existing;
        }

        return $this->handle($creator, $organization);
    }

    /**
     * The Kiswahili starter is separate from the org's first template:
     * an English library should not lose its default just because the
     * owner later wants a Swahili version.
     */
    public function ensureSwahiliForOrg(Organization $organization, User $creator): AgreementTemplate
    {
        $existing = AgreementTemplate::query()
            ->where('organization_id', $organization->id)
            ->whereNull('property_id')
            ->where('language', 'sw')
            ->orderBy('id')
            ->first();

        if ($existing instanceof AgreementTemplate) {
            return $existing;
        }

        return $this->handle($creator, $organization, 'sw');
    }

    public static function body(): string
    {
        return <<<'HTML'
        <h2>Residential Tenancy Agreement</h2>
        <p>This agreement is made between <strong>{{organization_name}}</strong> (the Landlord) and <strong>{{occupant_name}}</strong> (the Tenant).</p>
        <h3>1. Premises</h3>
        <p>The Landlord lets to the Tenant <strong>{{unit_name}}</strong> at <strong>{{property_name}}</strong>, to be used as a residence only.</p>
        <h3>2. Term</h3>
        <p>The tenancy begins on <strong>{{start_date}}</strong> and continues {{rent_frequency}} until either party gives one month's written notice.</p>
        <h3>3. Rent</h3>
        <p>The Tenant pays <strong>{{rent_amount}} {{currency}}</strong> {{rent_frequency}}, in advance and without deduction. A refundable deposit was collected on move-in as receipted.</p>
        <h3>4. Utilities and extras</h3>
        <p>Utility billing for this unit: {{utility_charges}}. Additional agreed charges: {{additional_charges}}.</p>
        <h3>5. Tenant obligations</h3>
        <p>The Tenant keeps the premises clean and in good repair, allows reasonable access for inspection and maintenance on 24 hours' notice, and does not sublet without the Landlord's written consent.</p>
        <h3>6. Termination</h3>
        <p>Either party may end this tenancy with one month's written notice. Unpaid rent and damages beyond fair wear and tear may be deducted from the deposit, with the balance refunded within 30 days of handover.</p>
        <p>Signed: ______________________ (Landlord) &nbsp;&nbsp; ______________________ (Tenant) &nbsp;&nbsp; Date: __________</p>
        HTML;
    }

    public static function swahiliBody(): string
    {
        return <<<'HTML'
        <h2>Mkataba wa Upangaji wa Nyumba</h2>
        <p>Mkataba huu umefanywa kati ya <strong>{{organization_name}}</strong> (Mwenye Nyumba) na <strong>{{occupant_name}}</strong> (Mpangaji).</p>
        <h3>1. Nyumba</h3>
        <p>Mwenye Nyumba anampangisha Mpangaji <strong>{{unit_name}}</strong> katika <strong>{{property_name}}</strong>, kwa matumizi ya makazi tu.</p>
        <h3>2. Muda</h3>
        <p>Upangaji unaanza tarehe <strong>{{start_date}}</strong> na unaendelea {{rent_frequency}} hadi upande wowote utoe taarifa ya maandishi ya mwezi mmoja.</p>
        <h3>3. Kodi</h3>
        <p>Mpangaji analipa <strong>{{rent_amount}} {{currency}}</strong> {{rent_frequency}}, mapema na bila makato. Amana inayorejeshwa ilikusanywa wakati wa kuingia na risiti imetolewa.</p>
        <h3>4. Huduma na ada</h3>
        <p>Bili za huduma za chumba hiki: {{utility_charges}}. Ada nyingine zilizokubaliwa: {{additional_charges}}.</p>
        <h3>5. Wajibu wa mpangaji</h3>
        <p>Mpangaji anahifadhi nyumba safi na katika hali nzuri, anaruhusu ufikiaji wa ukaguzi na matengenezo kwa taarifa ya saa 24, na hapangishi mtu mwingine bila idhini ya maandishi ya Mwenye Nyumba.</p>
        <h3>6. Kumaliza mkataba</h3>
        <p>Upande wowote unaweza kumaliza upangaji kwa taarifa ya maandishi ya mwezi mmoja. Kodi isiyolipwa na uharibifu zaidi ya uchakavu wa kawaida vinaweza kukatwa kutoka kwenye amana, na salio litarejeshwa ndani ya siku 30 baada ya makabidhiano.</p>
        <p>Sahihi: ______________________ (Mwenye Nyumba) &nbsp;&nbsp; ______________________ (Mpangaji) &nbsp;&nbsp; Tarehe: __________</p>
        HTML;
    }
}
