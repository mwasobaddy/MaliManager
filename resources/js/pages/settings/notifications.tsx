import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { update as updateNotifications } from '@/routes/settings/notifications';

type Props = {
    events: string[];
    preferences: Record<string, string>;
};

const CHANNELS = [
    { value: 'auto', label: 'Automatic (my default channel)' },
    { value: 'mail', label: 'Email' },
    { value: 'sms', label: 'SMS' },
];

function eventLabel(event: string): string {
    return event
        .split('_')
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ');
}

export default function NotificationPreferences({
    events,
    preferences,
}: Props) {
    const [channels, setChannels] =
        useState<Record<string, string>>(preferences);
    const [saving, setSaving] = useState(false);

    function save() {
        setSaving(true);
        router.put(
            updateNotifications.url(),
            { preferences: channels },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <>
            <Head title="Notification preferences" />
            <div className="flex flex-1 flex-col gap-4">
                <Heading
                    level="h1"
                    title="Notifications"
                    description="Choose how each kind of message reaches you. Automatic follows your default channel."
                />
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-medium">
                            Channels per event
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        {events.map((event) => (
                            <div
                                key={event}
                                className="flex flex-wrap items-center justify-between gap-2"
                            >
                                <Label
                                    htmlFor={`channel-${event}`}
                                    className="text-sm font-medium"
                                >
                                    {eventLabel(event)}
                                </Label>
                                <Select
                                    value={channels[event] ?? 'auto'}
                                    onValueChange={(value) =>
                                        setChannels((current) => ({
                                            ...current,
                                            [event]: value,
                                        }))
                                    }
                                >
                                    <SelectTrigger
                                        id={`channel-${event}`}
                                        className="w-64"
                                        aria-label={`${eventLabel(event)} channel`}
                                    >
                                        <SelectValue placeholder="Channel" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {CHANNELS.map((channel) => (
                                            <SelectItem
                                                key={channel.value}
                                                value={channel.value}
                                            >
                                                {channel.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        ))}
                        <div>
                            <Button
                                type="button"
                                size="sm"
                                onClick={save}
                                disabled={saving}
                            >
                                Save preferences
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

NotificationPreferences.layout = {
    breadcrumbs: [{ title: 'Notifications' }],
};
