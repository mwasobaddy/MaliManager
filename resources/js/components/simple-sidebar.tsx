import { Link, router, usePage } from '@inertiajs/react';
import {
    Banknote,
    Building2,
    Home,
    Settings2,
    Sparkles,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import type { NavGroup } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Button } from '@/components/ui/button';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useT } from '@/lib/i18n';
import { overview as overviewIndex } from '@/routes/tenant';
import {
    index as paymentsIndex,
    create as paymentsCreate,
} from '@/routes/tenant/payments';
import { index as propertiesIndex } from '@/routes/tenant/properties';
import { update as updateSecurityPolicy } from '@/routes/tenant/security-policy';
import { edit as settingsEdit } from '@/routes/tenant/settings';
import { index as tenantsIndex } from '@/routes/tenant/tenants';
import type { NavItem } from '@/types';

/**
 * The Simple sidebar is deliberately four destinations. It is a lens over
 * the same organization, not a second product: every item points at a route
 * the permissions already gate.
 */
export function SimpleSidebar() {
    const { context } = usePage().props;
    const t = useT();
    const organization = context.organization;
    const permissions = context.permissions ?? [];
    const isOwner = context.is_owner;
    const canManagePayments = permissions.includes('payment.manage');
    const canRecordPayments =
        canManagePayments || permissions.includes('payment.record');

    const items: NavItem[] = [
        {
            title: isOwner ? t('nav.home') : t('nav.today'),
            href: overviewIndex(),
            icon: Home,
            activePrefix: '/overview',
        },
        {
            title: t('nav.houses'),
            href: propertiesIndex(),
            icon: Building2,
            activePrefix: '/properties',
        },
        {
            title: t('nav.tenants'),
            href: tenantsIndex(),
            icon: Users,
            activePrefix: '/tenants',
        },
        ...(canManagePayments
            ? [
                  {
                      title: t('nav.money'),
                      href: paymentsIndex(),
                      icon: Banknote,
                      activePrefix: '/payments',
                  },
              ]
            : canRecordPayments
              ? [
                    {
                        title: t('nav.record'),
                        href: paymentsCreate(),
                        icon: Banknote,
                        activePrefix: '/payments',
                    },
                ]
              : []),
        {
            title: t('nav.settings'),
            href: settingsEdit(),
            icon: Settings2,
            activePrefix: '/settings/workspace',
        },
    ];

    const groups: NavGroup[] = [{ label: 'Workspace', items }];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={overviewIndex()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {organization && (
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton asChild className="text-sm">
                                <Link href={overviewIndex()} prefetch>
                                    <Building2 className="size-4" />
                                    {organization.name}
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}

                <NavMain groups={groups} />

                {isOwner && (
                    <div className="mx-2 mt-2">
                        <Button
                            size="sm"
                            variant="ghost"
                            className="w-full justify-start text-muted-foreground"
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
                    </div>
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
