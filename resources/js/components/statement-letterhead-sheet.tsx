import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';
import { branding as brandingRoute } from '@/routes/tenant/statements';

type Brand = {
    display_name?: string | null;
    address?: string | null;
    phone?: string | null;
    email?: string | null;
    footer?: string | null;
    logo_path?: string | null;
};

type EffectiveBrand = {
    display_name: string;
    address: string | null;
    phone: string | null;
    email: string | null;
    footer: string | null;
    logo_url: string | null;
};

type PropertyBrand = {
    id: number;
    name: string;
    brand: Brand;
    effective: EffectiveBrand;
};

export type BrandingOptions = {
    organization: Brand;
    organization_effective: EffectiveBrand;
    properties: PropertyBrand[];
};

type Props = {
    open: boolean;
    onClose: () => void;
    branding: BrandingOptions;
    canManageOrganization: boolean;
};

export function StatementLetterheadSheet({
    open,
    onClose,
    branding,
    canManageOrganization,
}: Props) {
    const t = useT();

    const form = useForm<{
        target: 'organization' | 'property';
        property_id: number | null;
        display_name: string;
        address: string;
        phone: string;
        email: string;
        footer: string;
        logo: File | null;
        remove_logo: boolean;
    }>({
        target: canManageOrganization ? 'organization' : 'property',
        property_id:
            !canManageOrganization && branding.properties.length > 0
                ? branding.properties[0].id
                : null,
        display_name: '',
        address: '',
        phone: '',
        email: '',
        footer: '',
        logo: null,
        remove_logo: false,
    });

    const selectedProperty =
        form.data.target === 'property'
            ? branding.properties.find(
                  (property) => property.id === form.data.property_id,
              )
            : undefined;

    const source: Brand =
        form.data.target === 'property'
            ? (selectedProperty?.brand ?? {})
            : branding.organization;

    const effective: EffectiveBrand =
        form.data.target === 'property'
            ? (selectedProperty?.effective ?? branding.organization_effective)
            : branding.organization_effective;

    // Opening or switching target resets the inputs to that target's saved
    // overrides, so an empty field means "inherit" rather than a stale value.
    useEffect(() => {
        if (!open) {
            return;
        }

        form.setData({
            target: form.data.target,
            property_id: form.data.property_id,
            display_name: source.display_name ?? '',
            address: source.address ?? '',
            phone: source.phone ?? '',
            email: source.email ?? '',
            footer: source.footer ?? '',
            logo: null,
            remove_logo: false,
        });
        form.clearErrors();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, form.data.target, form.data.property_id]);

    function chooseTarget(value: string) {
        if (value === 'organization') {
            form.setData('target', 'organization');
            form.setData('property_id', null);

            return;
        }

        form.setData('target', 'property');
        form.setData(
            'property_id',
            form.data.property_id ?? branding.properties[0]?.id ?? null,
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.put(brandingRoute().url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <ResponsiveOverlay
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
            title={t('branding.title')}
            description={t('branding.description')}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing
                                ? t('branding.saving')
                                : t('branding.save'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'statement-letterhead-form',
                            disabled: form.processing,
                        },
                    ]}
                />
            }
        >
            <form
                id="statement-letterhead-form"
                onSubmit={submit}
                className="space-y-4 pb-4"
            >
                <div className="grid gap-2">
                    <Label htmlFor="brand-target">{t('branding.target')}</Label>
                    <Select
                        value={form.data.target}
                        onValueChange={chooseTarget}
                    >
                        <SelectTrigger id="brand-target">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {canManageOrganization && (
                                <SelectItem value="organization">
                                    {t('branding.organization_default')}
                                </SelectItem>
                            )}
                            {branding.properties.length > 0 && (
                                <SelectItem value="property">
                                    {t('branding.property')}
                                </SelectItem>
                            )}
                        </SelectContent>
                    </Select>
                </div>

                {form.data.target === 'property' && (
                    <div className="grid gap-2">
                        <Label htmlFor="brand-property">
                            {t('branding.choose_property')}
                        </Label>
                        <Select
                            value={String(form.data.property_id ?? '')}
                            onValueChange={(value) =>
                                form.setData('property_id', Number(value))
                            }
                        >
                            <SelectTrigger id="brand-property">
                                <SelectValue
                                    placeholder={t('branding.choose_property')}
                                />
                            </SelectTrigger>
                            <SelectContent>
                                {branding.properties.map((property) => (
                                    <SelectItem
                                        key={property.id}
                                        value={String(property.id)}
                                    >
                                        {property.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.property_id} />
                    </div>
                )}

                <div className="grid gap-2">
                    <Label htmlFor="brand-name">
                        {t('branding.display_name')}
                    </Label>
                    <Input
                        id="brand-name"
                        value={form.data.display_name}
                        placeholder={effective.display_name}
                        maxLength={120}
                        onChange={(event) =>
                            form.setData('display_name', event.target.value)
                        }
                    />
                    <p className="text-xs text-muted-foreground">
                        {t('branding.inherit_hint')}
                    </p>
                    <InputError message={form.errors.display_name} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="brand-address">
                        {t('branding.address')}
                    </Label>
                    <Input
                        id="brand-address"
                        value={form.data.address}
                        placeholder={effective.address ?? ''}
                        maxLength={255}
                        onChange={(event) =>
                            form.setData('address', event.target.value)
                        }
                    />
                    <InputError message={form.errors.address} />
                </div>

                <div className="grid gap-2 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="brand-phone">
                            {t('branding.phone')}
                        </Label>
                        <Input
                            id="brand-phone"
                            value={form.data.phone}
                            placeholder={effective.phone ?? ''}
                            maxLength={32}
                            onChange={(event) =>
                                form.setData('phone', event.target.value)
                            }
                        />
                        <InputError message={form.errors.phone} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="brand-email">
                            {t('branding.email')}
                        </Label>
                        <Input
                            id="brand-email"
                            type="email"
                            value={form.data.email}
                            placeholder={effective.email ?? ''}
                            maxLength={255}
                            onChange={(event) =>
                                form.setData('email', event.target.value)
                            }
                        />
                        <InputError message={form.errors.email} />
                    </div>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="brand-footer">{t('branding.footer')}</Label>
                    <Textarea
                        id="brand-footer"
                        value={form.data.footer}
                        placeholder={effective.footer ?? ''}
                        maxLength={500}
                        rows={3}
                        onChange={(event) =>
                            form.setData('footer', event.target.value)
                        }
                    />
                    <InputError message={form.errors.footer} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="brand-logo">{t('branding.logo')}</Label>
                    {effective.logo_url && !form.data.remove_logo && (
                        <img
                            src={effective.logo_url}
                            alt=""
                            className="h-12 w-auto object-contain"
                        />
                    )}
                    <Input
                        id="brand-logo"
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        onChange={(event) =>
                            form.setData(
                                'logo',
                                event.target.files?.[0] ?? null,
                            )
                        }
                    />
                    {source.logo_path && (
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.remove_logo}
                                onChange={(event) =>
                                    form.setData(
                                        'remove_logo',
                                        event.target.checked,
                                    )
                                }
                                className="size-4 accent-primary"
                            />
                            {t('branding.remove_logo')}
                        </label>
                    )}
                    <InputError message={form.errors.logo} />
                </div>
            </form>
        </ResponsiveOverlay>
    );
}
