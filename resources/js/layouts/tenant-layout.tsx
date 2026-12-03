import { Link, usePage } from '@inertiajs/react';
import { UserRound } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { TenantBottomNav } from '@/components/tenant-bottom-nav';
import { edit as profileEdit } from '@/routes/searcher/profile';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
};

/**
 * The tenant shell: no staff sidebar, no AI assistant, the four things a
 * renter does on a phone. Shared by rentals, payments, maintenance and the
 * receipt view stays chrome-free for printing.
 */
export default function TenantLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    const { auth } = usePage<PageProps>().props;
    const initials = (auth.user.name ?? '')
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');

    return (
        <div className="min-h-screen bg-background pb-24">
            <header className="sticky top-0 z-30 border-b border-border bg-background/95 backdrop-blur">
                <div className="mx-auto flex h-14 w-full max-w-3xl items-center justify-between px-4">
                    <Link href="/searcher/rentals" prefetch>
                        <AppLogo />
                    </Link>
                    <Link
                        href={profileEdit()}
                        aria-label="Profile"
                        className="grid size-9 place-items-center rounded-full bg-muted text-xs font-semibold text-muted-foreground"
                    >
                        {initials || <UserRound className="size-4" />}
                    </Link>
                </div>
            </header>
            <main className="mx-auto w-full max-w-3xl p-4">{children}</main>
            <TenantBottomNav />
        </div>
    );
}
