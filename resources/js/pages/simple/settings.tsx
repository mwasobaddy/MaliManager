import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    Bell,
    CreditCard,
    Languages,
    ReceiptText,
    ShieldCheck,
    Sparkles,
    UserRound,
    Users,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { edit as profileEdit } from '@/routes/profile';
import { edit as securityEdit } from '@/routes/security';
import { edit as notificationsEdit } from '@/routes/settings/notifications';
import { show as billingShow } from '@/routes/tenant/billing';
import { index as chargesIndex } from '@/routes/tenant/charges';
import { update as updateSecurityPolicy } from '@/routes/tenant/security-policy';
import { locale as localeRoute } from '@/routes/tenant/settings';
import { index as staffIndex } from '@/routes/tenant/staff';

type Props = {
    organization: { id: number; name: string; slug: string };
    locale: string;
    mode: string;
    can_manage_payments: boolean;
    can_manage_team: boolean;
    can_manage_charges: boolean;
    can_manage_billing: boolean;
    can_switch_mode: boolean;
};

type SettingsLink = {
    title: string;
    hint: string;
    href: string;
    icon: typeof CreditCard;
};

export default function SimpleSettings({
    locale,
    can_manage_payments,
    can_manage_team,
    can_manage_charges,
    can_manage_billing,
    can_switch_mode,
}: Props) {
    const t = useT();

    const links: SettingsLink[] = [
        ...(can_manage_payments
            ? [
                  {
                      title: t('settings.payments'),
                      hint: t('settings.payments_hint'),
                      href: '/payments/setup',
                      icon: CreditCard,
                  },
              ]
            : []),
        ...(can_manage_team
            ? [
                  {
                      title: t('settings.team'),
                      hint: t('settings.team_hint'),
                      href: staffIndex().url,
                      icon: Users,
                  },
              ]
            : []),
        ...(can_manage_charges
            ? [
                  {
                      title: t('settings.charges'),
                      hint: t('settings.charges_hint'),
                      href: chargesIndex().url,
                      icon: ReceiptText,
                  },
              ]
            : []),
        ...(can_manage_billing
            ? [
                  {
                      title: t('settings.plan'),
                      hint: t('settings.plan_hint'),
                      href: billingShow().url,
                      icon: Sparkles,
                  },
              ]
            : []),
        {
            title: t('settings.profile'),
            hint: t('settings.profile_hint'),
            href: profileEdit().url,
            icon: UserRound,
        },
        {
            title: t('settings.notifications'),
            hint: t('settings.notifications_hint'),
            href: notificationsEdit().url,
            icon: Bell,
        },
        {
            title: t('settings.security'),
            hint: t('settings.security_hint'),
            href: securityEdit().url,
            icon: ShieldCheck,
        },
    ];

    function chooseLocale(next: string) {
        if (next === locale) {
            return;
        }

        router.put(
            localeRoute().url,
            { locale: next },
            { preserveScroll: true, preserveState: true },
        );
    }

    return (
        <>
            <Head title={t('settings.title')} />

            <div className="mx-auto w-full max-w-3xl space-y-4 p-4 md:p-6">
                <header>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {t('settings.title')}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('settings.subtitle')}
                    </p>
                </header>

                <Card>
                    <CardContent className="space-y-3 pt-6">
                        <div className="flex items-center gap-2">
                            <Languages className="size-4 text-muted-foreground" />
                            <h2 className="text-sm font-semibold">
                                {t('settings.language')}
                            </h2>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {t('settings.language_hint')}
                        </p>

                        <div className="grid grid-cols-2 gap-2">
                            {[
                                { value: 'en', label: t('settings.english') },
                                { value: 'sw', label: t('settings.swahili') },
                            ].map((option) => (
                                <button
                                    key={option.value}
                                    type="button"
                                    onClick={() => chooseLocale(option.value)}
                                    className={cn(
                                        'flex min-h-12 items-center justify-between rounded-xl border px-3 text-left text-sm font-medium transition-colors',
                                        locale === option.value
                                            ? 'border-brand-primary-600 bg-brand-primary-100 text-primary-text'
                                            : 'border-border hover:bg-muted/50',
                                    )}
                                >
                                    {option.label}
                                    {locale === option.value && (
                                        <Badge variant="primary">✓</Badge>
                                    )}
                                </button>
                            ))}
                        </div>
                    </CardContent>
                </Card>

                <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                    {links.map((link) => (
                        <Link
                            key={link.title}
                            href={link.href}
                            className="flex items-center gap-3 p-3 transition-colors hover:bg-muted/50 sm:p-4"
                        >
                            <span className="grid size-9 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground">
                                <link.icon className="size-4" />
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-sm font-medium">
                                    {link.title}
                                </span>
                                <span className="block truncate text-xs text-muted-foreground">
                                    {link.hint}
                                </span>
                            </span>
                            <ArrowRight className="size-4 shrink-0 text-muted-foreground" />
                        </Link>
                    ))}
                </div>

                {can_switch_mode && (
                    <Card>
                        <CardContent className="space-y-3 pt-6">
                            <div>
                                <h2 className="text-sm font-semibold">
                                    {t('settings.mode')}
                                </h2>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {t('settings.mode_hint')}
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    router.put(
                                        updateSecurityPolicy().url,
                                        { mode: 'pro' },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <Sparkles className="size-4" />
                                {t('settings.switch_pro')}
                            </Button>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}
