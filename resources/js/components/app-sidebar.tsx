import { Link, router, usePage } from '@inertiajs/react';
import {
    BarChart3,
    Bookmark,
    Building2,
    Banknote,
    CreditCard,
    DoorOpen,
    FileText,
    FolderGit2,
    Gauge,
    History,
    LayoutGrid,
    ArrowLeftRight,
    Map,
    Plus,
    ReceiptText,
    ScrollText,
    Shield,
    Sparkles,
    Tags,
    Trash2,
    Undo2,
    Users,
    UserRound,
    Wand2,
    Wrench,
    ClipboardCheck,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import type { NavGroup } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { usePropertyPicker } from '@/components/property-picker-dialog';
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
import { dashboard as centralDashboard } from '@/routes';
import { home as guestHome } from '@/routes/guest';
import { index as platformAuditIndex } from '@/routes/platform/audit';
import { index as platformExpensesIndex } from '@/routes/platform/expenses';
import { index as organizationsIndex } from '@/routes/platform/organizations';
import { index as plansIndex } from '@/routes/platform/plans';
import { index as propertyTypesIndex } from '@/routes/platform/property-types';
import { index as rolesIndex } from '@/routes/platform/roles';
import { index as subscriptionPaymentsIndex } from '@/routes/platform/subscription-payments';
import { index as platformTrashIndex } from '@/routes/platform/trash';
import { index as usersIndex } from '@/routes/platform/users';
import { rentals as searcherRentals } from '@/routes/searcher';
import { index as maintenanceRoute } from '@/routes/searcher/maintenance';
import { overview as overviewIndex } from '@/routes/tenant';
import agreementTemplates, {
    orgIndex as agreementTemplatesIndex,
} from '@/routes/tenant/agreement-templates';
import { edit as aiSettingsEdit } from '@/routes/tenant/ai-settings';
import { index as auditIndex } from '@/routes/tenant/audit';
import { show as billingShow } from '@/routes/tenant/billing';
import { index as depositRefundsIndex } from '@/routes/tenant/deposit-refunds';
import { page as draftingPageIndex } from '@/routes/tenant/drafting';
import { index as expensesIndex } from '@/routes/tenant/expenses';
import { create as expensesCreate } from '@/routes/tenant/expenses';
import { index as inspectionsIndex } from '@/routes/tenant/inspections';
import { index as landParcelsIndex } from '@/routes/tenant/land-parcels';
import { index as leasesIndex } from '@/routes/tenant/leases';
import { index as maintenanceIndex } from '@/routes/tenant/maintenance';
import { index as occupantsIndex } from '@/routes/tenant/occupants';
import { index as paymentsIndex } from '@/routes/tenant/payments';
import { create as paymentsCreate } from '@/routes/tenant/payments';
import {
    dashboard as propertyDashboard,
    index as propertiesIndex,
} from '@/routes/tenant/properties';
import { index as reportsNavIndex } from '@/routes/tenant/reports';
import { update as updateSecurityPolicy } from '@/routes/tenant/security-policy';
import { index as staffIndex } from '@/routes/tenant/staff';
import { index as staffRolesIndex } from '@/routes/tenant/roles';
import { index as trashIndex } from '@/routes/tenant/trash';
import { index as unitsIndex } from '@/routes/tenant/units';
import { index as utilityReadingsIndex } from '@/routes/tenant/utilities';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { context } = usePage().props;
    const property = context?.property;
    const organization = context?.organization;
    // Simple mode is a lens, never a lock (see the nav trim below): the
    // value is shared per organization in HandleInertiaRequests.
    const simpleMode = organization?.mode === 'simple';
    const canManageStaff =
        context?.permissions?.includes('staff.manage') ?? false;
    const canManageStaffRoles =
        context?.permissions?.includes('role.manage') ?? false;
    const canManageOccupants =
        context?.permissions?.includes('occupant.manage') ?? false;
    const canManageLandParcels =
        context?.permissions?.includes('land_parcel.manage') ?? false;
    const canManageProperties =
        context?.permissions?.includes('property.manage') ?? false;

    const canManageUnits =
        context?.permissions?.includes('unit.manage') ?? false;
    const canManageInspections =
        context?.permissions?.includes('inspection.manage') ?? false;
    const canViewLeases =
        context?.permissions?.includes('lease.manage') ?? false;
    const canManageTemplates =
        context?.permissions?.includes('lease.manage_templates') ?? false;
    const canManageExpenses =
        context?.permissions?.includes('expense.manage') ?? false;
    const canRecordExpenses =
        canManageExpenses ||
        (context?.permissions?.includes('expense.record') ?? false);
    const isOwner =
        (context as { is_owner?: boolean } | undefined)?.is_owner ?? false;
    const canManageMaintenance =
        context?.permissions?.includes('maintenance.manage') ?? false;
    const canManagePayments =
        context?.permissions?.includes('payment.manage') ?? false;
    const canRecordPayments =
        canManagePayments ||
        (context?.permissions?.includes('payment.record') ?? false);
    const canViewReports =
        context?.permissions?.includes('lease.manage_templates') ?? false;
    const canViewAudit = context?.permissions?.includes('audit.view') ?? false;
    const canRaiseMaintenance =
        usePage().props.auth?.canRaiseMaintenance ?? false;
    const canBecomeLandlord = usePage().props.auth?.canBecomeLandlord ?? false;
    // Trash shows when the actor may delete anything: the controller then
    // filters modules by the matching destroy gate, so this is only the
    // door, never the fence.
    const canSeeTrash =
        canManageUnits ||
        canManageOccupants ||
        canManageInspections ||
        canManageMaintenance ||
        canManageExpenses ||
        canManagePayments ||
        canManageStaff ||
        canManageLandParcels;

    type WorkspaceLink = {
        organization_id: number;
        organization_name: string;
        role: string;
        url: string;
    };
    type RecentSearch = {
        id: number;
        name: string;
        filters: Record<string, string | number | null>;
    };
    const workspaces =
        (usePage().props.workspaces as WorkspaceLink[] | undefined) ?? [];
    const recentSearches =
        (usePage().props.recentSearches as RecentSearch[] | undefined) ?? [];

    const runSavedSearch = (search: RecentSearch) => {
        router.get(
            guestHome.url({ query: search.filters }),
            {},
            { preserveScroll: true },
        );
    };
    const aiEnabled = usePage().props.auth?.ai_enabled ?? false;
    const authPermissions = usePage().props.auth?.permissions ?? [];
    const canManageRoles = authPermissions.includes('manage roles');
    const canManagePropertyTypes = authPermissions.includes(
        'property-type.manage',
    );
    const canViewAnyAudit = authPermissions.includes('view audit');
    const canManageUsers = authPermissions.includes('user.manage');
    const canManageOrganizations = authPermissions.includes(
        'organization.manage',
    );
    const canManagePlans = authPermissions.includes('plan.manage');
    const canManageSubscriptionPayments = authPermissions.includes(
        'subscription.manage',
    );
    const canManagePlatformExpenses = authPermissions.includes(
        'platform-expense.manage',
    );
    const canAccessAdminDashboard = authPermissions.includes(
        'access admin dashboard',
    );
    const canSeePlatformTrash = [
        'user.delete',
        'organization.delete',
        'plan.delete',
        'subscription.delete',
        'platform-expense.delete',
        'property-type.delete',
        'role.delete',
    ].some((permission) => authPermissions.includes(permission));
    const { open, hasMultipleAssets } = usePropertyPicker();

    const item = (
        title: string,
        href: NavItem['href'],
        icon: NavItem['icon'],
        onClick?: () => void,
        activePrefix?: NavItem['activePrefix'],
    ): NavItem => ({
        title,
        href,
        icon,
        onClick,
        activePrefix,
    });

    // Opens the cross-organization property picker so an admin can jump to a
    // different property or land parcel. Only shown when there is more than
    // one destination to switch between — a single asset needs no choosing.
    const switchPropertyItem = (): NavItem | null =>
        hasMultipleAssets
            ? {
                  title: 'Switch property or land',
                  icon: ArrowLeftRight,
                  onClick: open,
              }
            : null;

    const dropdown = (
        title: string,
        icon: NavItem['icon'],
        children: NavItem[],
    ): NavItem => ({
        title,
        href: children[0]?.href ?? '#',
        icon,
        children,
    });

    let navGroups: NavGroup[] = [];

    if (property) {
        const slug = property.slug;
        const groups: NavGroup[] = [
            {
                label: 'Property',
                items: [
                    item('Dashboard', propertyDashboard(slug), LayoutGrid),
                    ...(switchPropertyItem() ? [switchPropertyItem()!] : []),
                ],
            },
            {
                label: 'Operations',
                items: [
                    ...(canManageUnits
                        ? [item('Utilities', utilityReadingsIndex(), Gauge)]
                        : []),
                    item(
                        'Units',
                        unitsIndex({ query: { property: property.id } }),
                        Building2,
                        undefined,
                        '/units',
                    ),
                    ...(canManageOccupants
                        ? [
                              item(
                                  'Occupants',
                                  occupantsIndex(slug),
                                  UserRound,
                                  undefined,
                                  `/${slug}/occupants`,
                              ),
                          ]
                        : []),
                    ...(canViewLeases
                        ? [
                              item(
                                  'Leases',
                                  leasesIndex({ property: slug }),
                                  ScrollText,
                                  undefined,
                                  `/${slug}/leases`,
                              ),
                              item(
                                  'Deposit refunds',
                                  depositRefundsIndex(),
                                  Undo2,
                              ),
                          ]
                        : []),
                    ...(canManageInspections
                        ? [
                              item(
                                  'Inspections',
                                  inspectionsIndex(slug),
                                  ClipboardCheck,
                                  undefined,
                                  `/${slug}/inspections`,
                              ),
                          ]
                        : []),
                    ...(canManageMaintenance
                        ? [
                              item(
                                  'Maintenance',
                                  maintenanceIndex(),
                                  Wrench,
                                  undefined,
                                  '/maintenance',
                              ),
                          ]
                        : []),
                ],
            },
            {
                label: 'Money',
                items: [
                    ...(canManageExpenses
                        ? [
                              item(
                                  'Expenses',
                                  expensesIndex(),
                                  ReceiptText,
                                  undefined,
                                  '/expenses',
                              ),
                          ]
                        : []),
                    ...(canRecordExpenses
                        ? [
                              item(
                                  'Record expense',
                                  expensesCreate(),
                                  ReceiptText,
                                  undefined,
                                  '/expenses/create',
                              ),
                          ]
                        : []),
                    ...(canManagePayments
                        ? [
                              item(
                                  'Payments',
                                  paymentsIndex(),
                                  Banknote,
                                  undefined,
                                  '/payments',
                              ),
                          ]
                        : []),
                    ...(canRecordPayments
                        ? [
                              item(
                                  'Record payment',
                                  paymentsCreate(),
                                  Banknote,
                                  undefined,
                                  '/payments/create',
                              ),
                          ]
                        : []),
                ],
            },
            {
                label: 'Manage',
                items: [
                    ...(canManageStaff
                        ? [
                              item(
                                  'Team',
                                  staffIndex(),
                                  Users,
                                  undefined,
                                  '/staff',
                              ),
                          ]
                        : []),
                    ...(isOwner
                        ? [item('AI settings', aiSettingsEdit(), Sparkles)]
                        : []),
                    ...(canManageTemplates
                        ? [
                              item(
                                  'Agreement templates',
                                  agreementTemplates.propertyIndex({
                                      property: slug,
                                  }),
                                  FileText,
                                  undefined,
                                  `/${slug}/agreement-templates`,
                              ),
                          ]
                        : []),
                    ...(canViewAudit
                        ? [
                              item(
                                  'Audit log',
                                  auditIndex(),
                                  History,
                                  undefined,
                                  '/audit',
                              ),
                          ]
                        : []),
                    ...(canSeeTrash
                        ? [
                              item(
                                  'Trash',
                                  trashIndex(),
                                  Trash2,
                                  undefined,
                                  '/trash',
                              ),
                          ]
                        : []),
                    ...(canViewReports
                        ? [
                              item(
                                  'Reports',
                                  reportsNavIndex(),
                                  BarChart3,
                                  undefined,
                                  '/reports',
                              ),
                          ]
                        : []),
                    ...(aiEnabled && canManageTemplates
                        ? [item('AI drafting', draftingPageIndex(), Wand2)]
                        : []),
                ],
            },
        ];
        navGroups = groups;
    } else if (organization) {
        const groups: NavGroup[] = [
            {
                label: 'Assets',
                items: [
                    ...(switchPropertyItem() ? [switchPropertyItem()!] : []),
                    ...(canManageProperties
                        ? [
                              item(
                                  'Manage properties',
                                  propertiesIndex(),
                                  ArrowLeftRight,
                                  undefined,
                                  '/properties',
                              ),
                          ]
                        : []),
                    ...(canManageUnits
                        ? [
                              item('Utilities', utilityReadingsIndex(), Gauge),
                              item(
                                  'Units',
                                  unitsIndex(),
                                  DoorOpen,
                                  undefined,
                                  '/units',
                              ),
                          ]
                        : []),
                    ...(canManageLandParcels
                        ? [
                              item(
                                  'Land parcels',
                                  landParcelsIndex(),
                                  Map,
                                  undefined,
                                  '/land-parcels',
                              ),
                          ]
                        : []),
                ],
            },
            {
                label: 'Money',
                items: [
                    ...(canManageExpenses
                        ? [
                              item(
                                  'Expenses',
                                  expensesIndex(),
                                  ReceiptText,
                                  undefined,
                                  '/expenses',
                              ),
                          ]
                        : []),
                    ...(canRecordExpenses
                        ? [
                              item(
                                  'Record expense',
                                  expensesCreate(),
                                  ReceiptText,
                                  undefined,
                                  '/expenses/create',
                              ),
                          ]
                        : []),
                    ...(canManagePayments
                        ? [
                              item(
                                  'Payments',
                                  paymentsIndex(),
                                  Banknote,
                                  undefined,
                                  '/payments',
                              ),
                          ]
                        : []),
                    ...(canRecordPayments
                        ? [
                              item(
                                  'Record payment',
                                  paymentsCreate(),
                                  Banknote,
                                  undefined,
                                  '/payments/create',
                              ),
                          ]
                        : []),
                    ...(canViewLeases
                        ? [
                              item(
                                  'Deposit refunds',
                                  depositRefundsIndex(),
                                  Undo2,
                              ),
                          ]
                        : []),
                ],
            },
            {
                label: 'Upkeep',
                items: [
                    ...(canManageMaintenance
                        ? [
                              item(
                                  'Maintenance',
                                  maintenanceIndex(),
                                  Wrench,
                                  undefined,
                                  '/maintenance',
                              ),
                          ]
                        : []),
                ],
            },
            {
                label: 'Administration',
                items: [
                    ...(canManageStaffRoles
                        ? [
                              item(
                                  'Roles',
                                  staffRolesIndex(),
                                  Shield,
                                  undefined,
                                  '/roles',
                              ),
                          ]
                        : []),
                    ...(canManageStaff
                        ? [item('Staff', staffIndex(), Users)]
                        : []),
                    ...(isOwner
                        ? [item('Billing', billingShow(), CreditCard)]
                        : []),
                    ...(canManageTemplates
                        ? [
                              item(
                                  'Agreement templates',
                                  agreementTemplatesIndex(),
                                  FileText,
                                  undefined,
                                  '/agreement-templates',
                              ),
                          ]
                        : []),
                    ...(canViewReports
                        ? [
                              item(
                                  'Reports',
                                  reportsNavIndex(),
                                  BarChart3,
                                  undefined,
                                  '/reports',
                              ),
                          ]
                        : []),
                    ...(aiEnabled && canManageTemplates
                        ? [item('AI drafting', draftingPageIndex(), Wand2)]
                        : []),
                    ...(canViewAudit
                        ? [
                              item(
                                  'Audit log',
                                  auditIndex(),
                                  History,
                                  undefined,
                                  '/audit',
                              ),
                          ]
                        : []),
                    ...(canSeeTrash
                        ? [
                              item(
                                  'Trash',
                                  trashIndex(),
                                  Trash2,
                                  undefined,
                                  '/trash',
                              ),
                          ]
                        : []),
                ],
            },
        ];
        navGroups = groups;
    } else {
        const adminChildren: NavItem[] = [
            ...(canManageUsers ? [item('Users', usersIndex(), Users)] : []),
            ...(canManageOrganizations
                ? [item('Organizations', organizationsIndex(), Building2)]
                : []),
            ...(canManagePlans
                ? [item('Plans', plansIndex(), CreditCard)]
                : []),
            ...(canManageSubscriptionPayments
                ? [
                      item(
                          'Subscription payments',
                          subscriptionPaymentsIndex(),
                          ReceiptText,
                      ),
                  ]
                : []),
            ...(canManagePlatformExpenses
                ? [item('Platform expenses', platformExpensesIndex(), Wrench)]
                : []),
            ...(canManageRoles ? [item('Roles', rolesIndex(), UserRound)] : []),
            ...(canManagePropertyTypes
                ? [item('Property types', propertyTypesIndex(), Tags)]
                : []),
            ...(canViewAnyAudit
                ? [item('Platform audit', platformAuditIndex(), History)]
                : []),
            ...(canSeePlatformTrash
                ? [item('Trash', platformTrashIndex(), Trash2)]
                : []),
        ];

        navGroups = [
            {
                label: 'My account',
                items: [
                    item('Dashboard', centralDashboard(), LayoutGrid),
                    ...(switchPropertyItem() && canAccessAdminDashboard
                        ? [switchPropertyItem()!]
                        : []),
                    item('My rentals', searcherRentals(), Building2),
                    ...(canRaiseMaintenance
                        ? [
                              item(
                                  'Request maintenance',
                                  maintenanceRoute(),
                                  Wrench,
                              ),
                          ]
                        : []),
                    // The upgrade path stays visible until they own an
                    // organization; the page header keeps the louder CTA.
                    ...(canBecomeLandlord
                        ? [item('Become a landlord', '/become-landlord', Plus)]
                        : []),
                ],
            },
            // Dynamic sections: user-created content with a cap, per the
            // sidebar pattern — workspaces to jump between orgs, recent
            // searches to re-run in one tap. Full management lives on the
            // guest home, which no longer duplicates these as cards.
            ...(workspaces.length > 0
                ? [
                      {
                          label: 'Your workspaces',
                          items: workspaces.map((workspace) =>
                              item(
                                  workspace.organization_name,
                                  workspace.url,
                                  Building2,
                              ),
                          ),
                      },
                  ]
                : []),
            ...(recentSearches.length > 0
                ? [
                      {
                          label: 'Saved searches',
                          items: recentSearches.map((search) => ({
                              title: search.name,
                              icon: Bookmark,
                              onClick: () => runSavedSearch(search),
                          })),
                      },
                  ]
                : []),
            ...(adminChildren.length > 0
                ? [
                      {
                          label: 'Platform',
                          items: [
                              dropdown(
                                  'Administration',
                                  FolderGit2,
                                  adminChildren,
                              ),
                          ],
                      },
                  ]
                : []),
        ];
    }

    // Simple mode is a lens over tenant navigation — never a lock, and
    // never applied to the platform admin branch. Every route stays
    // reachable by URL; this only trims the sidebar to the daily jobs
    // plus money and team.
    if (simpleMode && (property || organization)) {
        const SIMPLE_TITLES = new Set([
            'Dashboard',
            'Overview',
            'Switch property or land',
            'Manage properties',
            'Land parcels',
            'Units',
            'Occupants',
            'Leases',
            'Maintenance',
            'Payments',
            'Expenses',
            'Deposit refunds',
            'Team',
            'Staff',
            'Roles',
            'Billing',
        ]);

        navGroups = navGroups
            .map((group) => ({
                ...group,
                items: group.items.filter((i) => SIMPLE_TITLES.has(i.title)),
            }))
            .filter((group) => group.items.length > 0);

        if (isOwner) {
            navGroups.push({
                label: 'View',
                items: [
                    {
                        title: 'Show all features',
                        icon: Sparkles,
                        onClick: () =>
                            router.put(
                                updateSecurityPolicy().url,
                                { mode: 'pro' },
                                { preserveScroll: true },
                            ),
                    },
                ],
            });
        }
    }

    const homeHref = property
        ? propertyDashboard(property.slug)
        : organization
          ? overviewIndex()
          : centralDashboard();

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={homeHref} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {property && (
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton asChild className="text-sm">
                                <Link href={propertyDashboard(property.slug)}>
                                    <Building2 className="size-4" />
                                    {property.name}
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}
                <NavMain
                    groups={navGroups.filter((group) => group.items.length > 0)}
                />
                {simpleMode &&
                    isOwner &&
                    (organization?.suggest_pro_mode ?? false) && (
                        <div className="mx-2 mt-2 rounded-lg border border-border p-3">
                            <p className="text-sm font-medium">
                                Outgrowing the simple view?
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Your organization now has the shape for the full
                                view — teams, reports and advanced tools.
                            </p>
                            <div className="mt-2 flex items-center gap-2">
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        router.put(
                                            updateSecurityPolicy().url,
                                            { mode: 'pro' },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Switch to Pro
                                </Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() =>
                                        router.put(
                                            updateSecurityPolicy().url,
                                            {
                                                dismiss_pro_suggestion: true,
                                            },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Not now
                                </Button>
                            </div>
                        </div>
                    )}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
