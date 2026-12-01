import { Link, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { index as notificationsIndex } from '@/routes/tenant/notifications';

export function Notifications() {
    const { context } = usePage().props;
    const unread = context?.unread_notifications ?? 0;
    const organization = context?.organization ?? null;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="group relative h-9 w-9 cursor-pointer coarse:h-11 coarse:w-11"
                    aria-label={
                        unread > 0
                            ? `${unread} unread notifications`
                            : 'Notifications'
                    }
                >
                    <Bell className="!size-5 opacity-80 group-hover:opacity-100" />
                    {unread > 0 && (
                        <Badge
                            variant="destructive"
                            className="absolute -top-0.5 -right-0.5 h-5 min-w-5 justify-center rounded-full px-1 text-[11px] tabular-nums"
                        >
                            {unread > 99 ? '99+' : unread}
                        </Badge>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent className="w-80" align="end">
                <DropdownMenuLabel className="font-normal">
                    <p className="text-sm font-medium">Notifications</p>
                    <p className="text-xs text-muted-foreground">
                        {unread === 0
                            ? "You're all caught up."
                            : `${unread} unread ${unread === 1 ? 'message' : 'messages'}.`}
                    </p>
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                {organization !== null ? (
                    <Link
                        href={notificationsIndex().url}
                        className="block px-2 py-6 text-center text-sm font-medium text-primary underline-offset-4 hover:underline"
                    >
                        Open the notification centre
                    </Link>
                ) : (
                    <p className="px-2 py-6 text-center text-sm text-muted-foreground">
                        No notifications yet.
                    </p>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
