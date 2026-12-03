import { Form, Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import { update as updateProfile } from '@/routes/searcher/profile';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
};

export default function SearcherProfile() {
    const t = useT();
    const { auth } = usePage<PageProps>().props;
    const user = auth.user;
    const [locale, setLocale] = useState(
        typeof user.locale === 'string' && user.locale === 'sw' ? 'sw' : 'en',
    );
    const [channel, setChannel] = useState(
        typeof user.notification_channel === 'string'
            ? user.notification_channel
            : 'email',
    );

    return (
        <>
            <Head title={t('tenant.profile_title')} />

            <div className="space-y-4">
                <header>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {t('tenant.profile_title')}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('tenant.profile_subtitle')}
                    </p>
                </header>

                <Card>
                    <CardContent className="pt-6">
                        <Form
                            {...updateProfile.form()}
                            options={{ preserveScroll: true }}
                            className="grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">
                                            {t('tenant.name')}
                                        </Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            defaultValue={user.name}
                                            required
                                            autoComplete="name"
                                        />
                                        <InputError message={errors.name} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="email">
                                            {t('tenant.email')}
                                        </Label>
                                        <Input
                                            id="email"
                                            name="email"
                                            type="email"
                                            defaultValue={user.email}
                                            required
                                            autoComplete="email"
                                        />
                                        <InputError message={errors.email} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="phone">
                                            {t('tenant.phone')}
                                        </Label>
                                        <Input
                                            id="phone"
                                            name="phone"
                                            type="tel"
                                            defaultValue={
                                                typeof user.phone === 'string'
                                                    ? user.phone
                                                    : ''
                                            }
                                            autoComplete="tel"
                                            placeholder="+254 712 345 678"
                                        />
                                        <InputError message={errors.phone} />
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
                                            <SelectTrigger id="locale">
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
                                        <InputError message={errors.locale} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="notification_channel">
                                            {t('tenant.reminder_channel')}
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
                                            <SelectTrigger id="notification_channel">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="email">
                                                    Email
                                                </SelectItem>
                                                <SelectItem value="sms">
                                                    SMS
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <p className="text-xs text-muted-foreground">
                                            {t('tenant.reminder_hint')}
                                        </p>
                                        <InputError
                                            message={
                                                errors.notification_channel
                                            }
                                        />
                                    </div>

                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="w-full sm:w-auto"
                                    >
                                        {processing
                                            ? t('tenant.saving')
                                            : t('tenant.save_profile')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
