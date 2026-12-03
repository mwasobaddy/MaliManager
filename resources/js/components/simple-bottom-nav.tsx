import { Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Banknote, Building2, Home, MoreHorizontal, Users } from 'lucide-react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { overview as overviewIndex } from '@/routes/tenant';
import {
    create as paymentsCreate,
    index as paymentsIndex,
} from '@/routes/tenant/payments';
import { index as propertiesIndex } from '@/routes/tenant/properties';
import { edit as settingsEdit } from '@/routes/tenant/settings';
import { index as tenantsIndex } from '@/routes/tenant/tenants';

type Item = {
    title: string;
    href: string;
    icon: LucideIcon;
};

/**
 * Phone navigation for the Simple workspace. The sidebar is still available
 * behind the trigger; this bar keeps the four daily jobs one thumb away.
 */
export function SimpleBottomNav() {
    const { context } = usePage().props;
    const t = useT();
    const permissions = context.permissions ?? [];
    const isOwner = context.is_owner;
    const canManagePayments = permissions.includes('payment.manage');
    const canRecordPayments =
        canManagePayments || permissions.includes('payment.record');
    const { isCurrentOrParentUrl } = useCurrentUrl();

    const items: Item[] = isOwner
        ? [
              { title: t('nav.home'), href: overviewIndex().url, icon: Home },
              {
                  title: t('nav.houses'),
                  href: propertiesIndex().url,
                  icon: Building2,
              },
              {
                  title: t('nav.tenants'),
                  href: tenantsIndex().url,
                  icon: Users,
              },
              ...(canManagePayments
                  ? [
                        {
                            title: t('nav.money'),
                            href: paymentsIndex().url,
                            icon: Banknote,
                        },
                    ]
                  : []),
          ]
        : canRecordPayments
          ? [
                {
                    title: t('nav.today'),
                    href: overviewIndex().url,
                    icon: Home,
                },
                {
                    title: t('nav.houses'),
                    href: propertiesIndex().url,
                    icon: Building2,
                },
                {
                    title: t('nav.record'),
                    href: paymentsCreate().url,
                    icon: Banknote,
                },
                {
                    title: t('nav.more'),
                    href: settingsEdit().url,
                    icon: MoreHorizontal,
                },
            ]
          : [
                { title: t('nav.home'), href: overviewIndex().url, icon: Home },
                {
                    title: t('nav.houses'),
                    href: propertiesIndex().url,
                    icon: Building2,
                },
                {
                    title: t('nav.tenants'),
                    href: tenantsIndex().url,
                    icon: Users,
                },
                {
                    title: t('nav.more'),
                    href: settingsEdit().url,
                    icon: MoreHorizontal,
                },
            ];

    return (
        <nav
            aria-label="Simple workspace"
            className="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden"
        >
            <div
                className="grid"
                style={{
                    gridTemplateColumns: `repeat(${items.length}, minmax(0, 1fr))`,
                }}
            >
                {items.map((item) => {
                    const active = isCurrentOrParentUrl(item.href);

                    return (
                        <Link
                            key={item.title}
                            href={item.href}
                            prefetch
                            aria-current={active ? 'page' : undefined}
                            className={cn(
                                'flex min-h-14 flex-col items-center justify-center gap-0.5 px-1 text-[11px] font-medium transition-colors',
                                active
                                    ? 'text-primary-text'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <item.icon className="size-5" />
                            <span>{item.title}</span>
                        </Link>
                    );
                })}
            </div>
        </nav>
    );
}
