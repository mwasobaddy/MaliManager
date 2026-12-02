import { Link, router, usePage } from '@inertiajs/react';
import { Banknote, Building2, Home, Sparkles, Users } from 'lucide-react';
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
import { overview as overviewIndex } from '@/routes/tenant';
import {
    index as paymentsIndex,
    create as paymentsCreate,
} from '@/routes/tenant/payments';
import { index as propertiesIndex } from '@/routes/tenant/properties';
import { update as updateSecurityPolicy } from '@/routes/tenant/security-policy';
import { index as tenantsIndex } from '@/routes/tenant/tenants';
import type { NavItem } from '@/types';

/**
 * The Simple sidebar is deliberately four destinations. It is a lens over
 * the same organization, not a second product: every item points at a route
 * the permissions already gate.
 */
export function SimpleSidebar() {
    const { context } = usePage().props;
    const organization = context.organization;
    const permissions = context.permissions ?? [];
    const isOwner = context.is_owner;
    const canManagePayments = permissions.includes('payment.manage');
    const canRecordPayments =
        canManagePayments || permissions.includes('payment.record');

    const items: NavItem[] = [
        {
            title: 'Home',
            href: overviewIndex(),
            icon: Home,
            activePrefix: '/overview',
        },
        {
            title: 'Houses',
            href: propertiesIndex(),
            icon: Building2,
            activePrefix: '/properties',
        },
        {
            title: 'Tenants',
            href: tenantsIndex(),
            icon: Users,
            activePrefix: '/tenants',
        },
        ...(canManagePayments
            ? [
                  {
                      title: 'Money',
                      href: paymentsIndex(),
                      icon: Banknote,
                      activePrefix: '/payments',
                  },
              ]
            : canRecordPayments
              ? [
                    {
                        title: 'Record payment',
                        href: paymentsCreate(),
                        icon: Banknote,
                        activePrefix: '/payments',
                    },
                ]
              : []),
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
                            Switch to full view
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
