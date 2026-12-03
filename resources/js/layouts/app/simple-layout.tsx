import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { ImpersonationBanner } from '@/components/impersonation-banner';
import { OfflinePaymentsBanner } from '@/components/offline-payments-banner';
import { PropertyPickerProvider } from '@/components/property-picker-dialog';
import { SimpleBottomNav } from '@/components/simple-bottom-nav';
import { SimpleSidebar } from '@/components/simple-sidebar';
import type { AppLayoutProps } from '@/types';

/**
 * The Simple shell: the same content region as the Pro layout, with the
 * four-destination sidebar and a phone bottom bar. Kept separate so Pro
 * navigation never has to carry Simple conditionals.
 */
export default function SimpleLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <PropertyPickerProvider>
            <AppShell variant="sidebar">
                <SimpleSidebar />
                <AppContent
                    variant="sidebar"
                    className="overflow-x-hidden pb-24 lg:pb-0"
                >
                    <ImpersonationBanner />
                    <AppSidebarHeader breadcrumbs={breadcrumbs} />
                    <div className="px-4 pt-3 md:px-6">
                        <OfflinePaymentsBanner />
                    </div>
                    {children}
                </AppContent>
            </AppShell>
            <SimpleBottomNav />
        </PropertyPickerProvider>
    );
}
