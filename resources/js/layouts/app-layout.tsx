import { usePage } from '@inertiajs/react';
import { AssistantWidget } from '@/components/assistant-widget';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import SimpleLayout from '@/layouts/app/simple-layout';
import type { BreadcrumbItem } from '@/types';

export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    const { context } = usePage().props;
    const simple = context.organization?.simple_v2 === true;

    if (simple) {
        return (
            <SimpleLayout breadcrumbs={breadcrumbs}>{children}</SimpleLayout>
        );
    }

    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>
            {children}
            <AssistantWidget />
        </AppLayoutTemplate>
    );
}
