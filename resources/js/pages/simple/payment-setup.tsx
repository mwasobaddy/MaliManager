import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Info } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';
import { index as paymentsIndex } from '@/routes/tenant/payments';
import {
    mpesa as updateMpesa,
    update as updatePaymentDetails,
} from '@/routes/tenant/payments/setup';
import { register as registerC2b } from '@/routes/tenant/payments/setup/mpesa';

type Props = {
    organization: { id: number; name: string; slug: string };
    payment_details: {
        paybill_number: string | null;
        account_reference: string | null;
        till_number: string | null;
        notes: string | null;
    };
    stk_available: boolean;
    mpesa: {
        environment: string;
        shortcode: string | null;
        shortcode_type: string;
        configured: boolean;
        c2b_registered: boolean;
        c2b_status: string | null;
        c2b_message: string | null;
        c2b_registered_at: string | null;
        c2b_confirmation_url: string | null;
        c2b_validation_url: string | null;
    };
};

export default function SimplePaymentSetup({
    payment_details,
    stk_available,
    mpesa,
}: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('payment_setup.title')} />

            <div className="mx-auto w-full max-w-3xl space-y-4 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href={paymentsIndex()}>
                            <ArrowLeft className="size-4" />
                            {t('nav.money')}
                        </Link>
                    </Button>
                    <h1 className="mt-2 text-2xl font-semibold tracking-tight">
                        {t('payment_setup.title')}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('payment_setup.subtitle')}
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>
                            {t('payment_setup.how_tenants_pay')}
                        </CardTitle>
                        <CardDescription>
                            {t('payment_setup.how_hint')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...updatePaymentDetails.form()}
                            options={{ preserveScroll: true }}
                            className="grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="paybill_number">
                                                {t('payment_setup.paybill')}
                                            </Label>
                                            <Input
                                                id="paybill_number"
                                                name="paybill_number"
                                                inputMode="numeric"
                                                placeholder="522522"
                                                defaultValue={
                                                    payment_details.paybill_number ??
                                                    ''
                                                }
                                            />
                                            <InputError
                                                message={errors.paybill_number}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="till_number">
                                                {t('payment_setup.till')}
                                            </Label>
                                            <Input
                                                id="till_number"
                                                name="till_number"
                                                inputMode="numeric"
                                                placeholder="555666"
                                                defaultValue={
                                                    payment_details.till_number ??
                                                    ''
                                                }
                                            />
                                            <InputError
                                                message={errors.till_number}
                                            />
                                        </div>
                                        <div className="grid gap-2 sm:col-span-2">
                                            <Label htmlFor="account_reference">
                                                {t(
                                                    'payment_setup.account_reference',
                                                )}
                                            </Label>
                                            <Input
                                                id="account_reference"
                                                name="account_reference"
                                                placeholder="UNIT or tenant phone"
                                                defaultValue={
                                                    payment_details.account_reference ??
                                                    ''
                                                }
                                            />
                                            <p className="text-xs text-muted-foreground">
                                                {t(
                                                    'payment_setup.account_hint',
                                                )}
                                            </p>
                                            <InputError
                                                message={
                                                    errors.account_reference
                                                }
                                            />
                                        </div>
                                        <div className="grid gap-2 sm:col-span-2">
                                            <Label htmlFor="notes">
                                                Notes for tenants
                                            </Label>
                                            <Input
                                                id="notes"
                                                name="notes"
                                                placeholder="Rent is due by the 5th."
                                                defaultValue={
                                                    payment_details.notes ?? ''
                                                }
                                            />
                                            <InputError
                                                message={errors.notes}
                                            />
                                        </div>
                                    </div>

                                    <div
                                        className={
                                            stk_available
                                                ? 'flex items-start gap-2 rounded-lg border border-status-success-bg bg-status-success-bg p-3 text-sm text-status-success-fg'
                                                : 'flex items-start gap-2 rounded-lg border border-border bg-muted/40 p-3 text-sm text-muted-foreground'
                                        }
                                    >
                                        {stk_available ? (
                                            <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
                                        ) : (
                                            <Info className="mt-0.5 size-4 shrink-0" />
                                        )}
                                        <p>
                                            {stk_available
                                                ? t('payment_setup.pay_now_on')
                                                : t(
                                                      'payment_setup.pay_now_off',
                                                  )}
                                        </p>
                                    </div>

                                    <div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {processing
                                                ? t('common.saving')
                                                : t(
                                                      'payment_setup.save_details',
                                                  )}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('payment_setup.daraja')}</CardTitle>
                        <CardDescription>
                            {t('payment_setup.daraja_hint')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...updateMpesa.form()}
                            options={{ preserveScroll: true }}
                            className="grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="environment">
                                                Environment
                                            </Label>
                                            <select
                                                id="environment"
                                                name="environment"
                                                defaultValue={mpesa.environment}
                                                className="h-10 rounded-md border border-input bg-transparent px-3 text-sm"
                                            >
                                                <option value="sandbox">
                                                    Sandbox
                                                </option>
                                                <option value="live">
                                                    Live
                                                </option>
                                            </select>
                                            <InputError
                                                message={errors.environment}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="shortcode_type">
                                                Collection type
                                            </Label>
                                            <select
                                                id="shortcode_type"
                                                name="shortcode_type"
                                                defaultValue={
                                                    mpesa.shortcode_type
                                                }
                                                className="h-10 rounded-md border border-input bg-transparent px-3 text-sm"
                                            >
                                                <option value="paybill">
                                                    Paybill
                                                </option>
                                                <option value="till">
                                                    Buy Goods till
                                                </option>
                                            </select>
                                            <InputError
                                                message={errors.shortcode_type}
                                            />
                                        </div>
                                        <div className="grid gap-2 sm:col-span-2">
                                            <Label htmlFor="mpesa-shortcode">
                                                Shortcode
                                            </Label>
                                            <Input
                                                id="mpesa-shortcode"
                                                name="shortcode"
                                                inputMode="numeric"
                                                defaultValue={
                                                    mpesa.shortcode ?? ''
                                                }
                                                placeholder="174379"
                                            />
                                            <InputError
                                                message={errors.shortcode}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="consumer_key">
                                                Consumer key
                                            </Label>
                                            <Input
                                                id="consumer_key"
                                                name="consumer_key"
                                                type="password"
                                                autoComplete="off"
                                                placeholder={
                                                    mpesa.configured
                                                        ? 'Leave blank to keep'
                                                        : t(
                                                              'payment_setup.consumer_key',
                                                          )
                                                }
                                            />
                                            <InputError
                                                message={errors.consumer_key}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="consumer_secret">
                                                Consumer secret
                                            </Label>
                                            <Input
                                                id="consumer_secret"
                                                name="consumer_secret"
                                                type="password"
                                                autoComplete="off"
                                                placeholder={
                                                    mpesa.configured
                                                        ? 'Leave blank to keep'
                                                        : t(
                                                              'payment_setup.consumer_secret',
                                                          )
                                                }
                                            />
                                            <InputError
                                                message={errors.consumer_secret}
                                            />
                                        </div>
                                        <div className="grid gap-2 sm:col-span-2">
                                            <Label htmlFor="passkey">
                                                Lipa na M-Pesa passkey
                                            </Label>
                                            <Input
                                                id="passkey"
                                                name="passkey"
                                                type="password"
                                                autoComplete="off"
                                                placeholder={
                                                    mpesa.configured
                                                        ? 'Leave blank to keep'
                                                        : t(
                                                              'payment_setup.passkey',
                                                          )
                                                }
                                            />
                                            <InputError
                                                message={errors.passkey}
                                            />
                                        </div>
                                    </div>

                                    <div
                                        className={
                                            mpesa.configured
                                                ? 'flex items-center gap-2 rounded-lg bg-status-success-bg p-3 text-sm text-status-success-fg'
                                                : 'rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground'
                                        }
                                    >
                                        {mpesa.configured
                                            ? t('payment_setup.connected')
                                            : t(
                                                  'payment_setup.credentials_hint',
                                              )}
                                    </div>

                                    <div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {processing
                                                ? t('common.saving')
                                                : t(
                                                      'payment_setup.save_credentials',
                                                  )}
                                        </Button>
                                    </div>

                                    {mpesa.configured && (
                                        <div className="space-y-2 rounded-lg border border-border p-3 text-sm">
                                            <p className="font-medium">
                                                {mpesa.c2b_registered
                                                    ? t(
                                                          'payment_setup.c2b_registered',
                                                      )
                                                    : mpesa.c2b_status ===
                                                        'failed'
                                                      ? t(
                                                            'payment_setup.c2b_failed',
                                                        )
                                                      : t(
                                                            'payment_setup.c2b_pending',
                                                        )}
                                            </p>
                                            {mpesa.c2b_message && (
                                                <p className="text-xs text-muted-foreground">
                                                    {mpesa.c2b_message}
                                                </p>
                                            )}
                                            {mpesa.c2b_registered_at && (
                                                <p className="text-xs text-muted-foreground">
                                                    {t(
                                                        'payment_setup.c2b_registered_at',
                                                        {
                                                            date: mpesa.c2b_registered_at,
                                                        },
                                                    )}
                                                </p>
                                            )}
                                            {mpesa.c2b_confirmation_url && (
                                                <p className="text-xs break-all text-muted-foreground">
                                                    {mpesa.c2b_confirmation_url}
                                                </p>
                                            )}
                                            <p className="text-xs text-muted-foreground">
                                                {t('payment_setup.c2b_hint')}
                                            </p>
                                            <Form
                                                {...registerC2b.form()}
                                                options={{
                                                    preserveScroll: true,
                                                }}
                                            >
                                                {({
                                                    processing: registering,
                                                }) => (
                                                    <Button
                                                        type="submit"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={registering}
                                                    >
                                                        {registering
                                                            ? t(
                                                                  'payment_setup.registering_c2b',
                                                              )
                                                            : mpesa.c2b_registered
                                                              ? t(
                                                                    'payment_setup.reregister_c2b',
                                                                )
                                                              : t(
                                                                    'payment_setup.register_c2b',
                                                                )}
                                                    </Button>
                                                )}
                                            </Form>
                                        </div>
                                    )}
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
