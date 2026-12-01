import { Form, Head, Link } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Empty } from '@/components/ui/empty';
import * as notificationRoutes from '@/routes/tenant/notifications';

type TenantNotification = {
    id: number;
    event: string;
    event_label: string;
    channel: string;
    subject: string | null;
    body: string | null;
    status: string;
    read: boolean;
    sent_at: string | null;
    created_at: string | null;
};

type Props = {
    notifications: TenantNotification[];
    unread_count: number;
};

export default function NotificationsIndex({
    notifications,
    unread_count,
}: Props) {
    return (
        <>
            <Head title="Notifications" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Heading
                        level="h1"
                        title="Notifications"
                        description={
                            unread_count === 0
                                ? "You're all caught up."
                                : `${unread_count} unread ${unread_count === 1 ? 'message' : 'messages'}.`
                        }
                    />
                    {unread_count > 0 && (
                        <Form
                            {...notificationRoutes.readAll.form()}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="outline"
                                    disabled={processing}
                                >
                                    <CheckCheck className="size-4" />
                                    Mark all as read
                                </Button>
                            )}
                        </Form>
                    )}
                </div>

                <Card>
                    <CardContent className="p-4">
                        {notifications.length === 0 ? (
                            <Empty
                                title="No notifications yet"
                                description="Reminders, digests, and updates will land here."
                            />
                        ) : (
                            <ul className="grid gap-2">
                                {notifications.map((notification) => (
                                    <li
                                        key={notification.id}
                                        className={`rounded-lg border p-3 ${notification.read ? 'border-border-strong' : 'border-brand-accent bg-brand-accent/5'}`}
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="flex flex-wrap items-center gap-2 text-sm font-medium">
                                                    <Bell className="size-4 shrink-0 text-muted-foreground" />
                                                    {notification.subject ??
                                                        notification.event_label}
                                                </p>
                                                {notification.body && (
                                                    <p className="mt-1 line-clamp-3 text-sm text-muted-foreground">
                                                        {notification.body}
                                                    </p>
                                                )}
                                                <p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                    <Badge variant="secondary">
                                                        {
                                                            notification.event_label
                                                        }
                                                    </Badge>
                                                    <Badge variant="outline">
                                                        {notification.channel}
                                                    </Badge>
                                                    {notification.status ===
                                                        'failed' && (
                                                        <Badge variant="destructive">
                                                            failed to send
                                                        </Badge>
                                                    )}
                                                    <span className="tabular-nums">
                                                        {notification.sent_at ??
                                                            notification.created_at}
                                                    </span>
                                                </p>
                                            </div>
                                            {!notification.read && (
                                                <Form
                                                    {...notificationRoutes.read.form(
                                                        notification.id,
                                                    )}
                                                    options={{
                                                        preserveScroll: true,
                                                    }}
                                                >
                                                    {({ processing }) => (
                                                        <Button
                                                            type="submit"
                                                            size="sm"
                                                            variant="ghost"
                                                            disabled={
                                                                processing
                                                            }
                                                        >
                                                            Mark as read
                                                        </Button>
                                                    )}
                                                </Form>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-medium">
                            Manage how messages reach you
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Link
                            href="/settings/notifications"
                            className="text-sm font-medium text-primary underline-offset-4 hover:underline"
                        >
                            Choose a channel per event
                        </Link>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

NotificationsIndex.layout = {
    breadcrumbs: [{ title: 'Notifications' }],
};
