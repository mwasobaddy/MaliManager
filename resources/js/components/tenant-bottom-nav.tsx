import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    ClipboardCheck,
    CreditCard,
    Home,
    Wrench,
    UserRound,
} from 'lucide-react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { rentals as rentalsIndex } from '@/routes/searcher';
import { index as inspectionsIndex } from '@/routes/searcher/inspections';
import { index as maintenanceIndex } from '@/routes/searcher/maintenance';
import { index as paymentsIndex } from '@/routes/searcher/payments';
import { edit as profileEdit } from '@/routes/searcher/profile';

type Item = {
    title: string;
    href: string;
    icon: LucideIcon;
};

export function TenantBottomNav() {
    const t = useT();
    const { isCurrentOrParentUrl } = useCurrentUrl();

    const items: Item[] = [
        { title: t('tenant.nav.home'), href: rentalsIndex().url, icon: Home },
        {
            title: t('tenant.nav.payments'),
            href: paymentsIndex().url,
            icon: CreditCard,
        },
        {
            title: t('inspection.my_reports'),
            href: inspectionsIndex().url,
            icon: ClipboardCheck,
        },
        {
            title: t('tenant.nav.issues'),
            href: maintenanceIndex().url,
            icon: Wrench,
        },
        {
            title: t('tenant.nav.profile'),
            href: profileEdit().url,
            icon: UserRound,
        },
    ];

    return (
        <nav
            aria-label="Tenant workspace"
            className="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur"
        >
            <div
                className="mx-auto grid max-w-3xl"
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
