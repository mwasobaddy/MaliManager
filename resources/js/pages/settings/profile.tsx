import { Form, Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useT } from '@/lib/i18n';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
};

export default function Profile({
    mustVerifyEmail,
    status,
}: {
    mustVerifyEmail: boolean;
    status?: string;
}) {
    const { auth } = usePage<PageProps>().props;
    const t = useT();
    const [locale, setLocale] = useState(
        typeof auth.user.locale === 'string' ? auth.user.locale : 'en',
    );
    const [channel, setChannel] = useState(
        typeof auth.user.notification_channel === 'string'
            ? auth.user.notification_channel
            : 'email',
    );

    return (
        <>
            <Head title="Profile settings" />

            <h1 className="sr-only">Profile settings</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Profile"
                    description="Update your name, email address and reminder channel"
                />

                <Form
                    {...ProfileController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>

                                <Input
                                    id="name"
                                    className="mt-1 block w-full"
                                    defaultValue={auth.user.name}
                                    name="name"
                                    required
                                    autoComplete="name"
                                    placeholder="Full name"
                                />

                                <InputError
                                    className="mt-2"
                                    message={errors.name}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>

                                <Input
                                    id="email"
                                    type="email"
                                    className="mt-1 block w-full"
                                    defaultValue={auth.user.email}
                                    name="email"
                                    required
                                    autoComplete="username"
                                    placeholder="Email address"
                                />

                                <InputError
                                    className="mt-2"
                                    message={errors.email}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="phone">Phone number</Label>

                                <Input
                                    id="phone"
                                    type="tel"
                                    className="mt-1 block w-full"
                                    defaultValue={
                                        typeof auth.user.phone === 'string'
                                            ? auth.user.phone
                                            : ''
                                    }
                                    name="phone"
                                    autoComplete="tel"
                                    placeholder="+254 712 345 678"
                                />

                                <InputError
                                    className="mt-2"
                                    message={errors.phone}
                                />
                            </div>

                            {mustVerifyEmail &&
                                auth.user.email_verified_at === null && (
                                    <div>
                                        <p className="-mt-4 text-sm text-muted-foreground">
                                            Your email address is unverified.{' '}
                                            <TextLink href={send()} as="button">
                                                Click here to re-send the
                                                verification email.
                                            </TextLink>
                                        </p>

                                        {status ===
                                            'verification-link-sent' && (
                                            <div className="mt-2 text-sm font-medium text-status-success">
                                                A new verification link has been
                                                sent to your email address.
                                            </div>
                                        )}
                                    </div>
                                )}

                            <div className="grid gap-2">
                                <Label htmlFor="notification_channel">
                                    Reminder channel
                                </Label>

                                <input
                                    type="hidden"
                                    name="notification_channel"
                                    value={channel}
                                />
                                <Select
                                    value={channel}
                                    onValueChange={setChannel}
                                >
                                    <SelectTrigger
                                        id="notification_channel"
                                        className="mt-1 w-full"
                                    >
                                        <SelectValue placeholder="How reminders reach you" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="email">
                                            Email
                                        </SelectItem>
                                        <SelectItem value="sms">SMS</SelectItem>
                                    </SelectContent>
                                </Select>
                                <p className="text-xs text-muted-foreground">
                                    Billing and rent reminders arrive on this
                                    channel.
                                </p>

                                <InputError
                                    className="mt-2"
                                    message={errors.notification_channel}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="locale">
                                    {t('tenant.language')}
                                </Label>

                                <input
                                    type="hidden"
                                    name="locale"
                                    value={locale}
                                />
                                <Select
                                    value={locale}
                                    onValueChange={setLocale}
                                >
                                    <SelectTrigger
                                        id="locale"
                                        className="mt-1 w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="en">
                                            {t('tenant.english')}
                                        </SelectItem>
                                        <SelectItem value="sw">
                                            {t('tenant.kiswahili')}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <p className="text-xs text-muted-foreground">
                                    {t('tenant.language_hint')}
                                </p>

                                <InputError
                                    className="mt-2"
                                    message={errors.locale}
                                />
                            </div>

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing}
                                    data-test="update-profile-button"
                                >
                                    Save
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>

            <DeleteUser />
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profile settings',
            href: edit(),
        },
    ],
};
