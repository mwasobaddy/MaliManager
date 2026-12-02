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
import { index as paymentsIndex } from '@/routes/tenant/payments';
import {
    mpesa as updateMpesa,
    update as updatePaymentDetails,
} from '@/routes/tenant/payments/setup';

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
    };
};

export default function SimplePaymentSetup({
    payment_details,
    stk_available,
    mpesa,
}: Props) {
    return (
        <>
            <Head title="Payment setup" />

            <div className="mx-auto w-full max-w-3xl space-y-4 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href={paymentsIndex()}>
                            <ArrowLeft className="size-4" />
                            Money
                        </Link>
                    </Button>
                    <h1 className="mt-2 text-2xl font-semibold tracking-tight">
                        Payment setup
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        These details appear on the tenant&apos;s phone and in
                        reminders.
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>How tenants pay</CardTitle>
                        <CardDescription>
                            Add a paybill, a till, or both. Everything is
                            optional.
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
                                                M-Pesa paybill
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
                                                M-Pesa till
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
                                                Account reference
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
                                                Tell tenants to type the unit
                                                name (for example A-12) as the
                                                account number.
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
                                                ? 'Tenants can tap Pay now and receive an M-Pesa prompt on their phone.'
                                                : 'Pay now is off until your Daraja credentials below are saved. Tenants can still pay using the details above.'}
                                        </p>
                                    </div>

                                    <div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {processing
                                                ? 'Saving…'
                                                : 'Save payment details'}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>M-Pesa API (Daraja)</CardTitle>
                        <CardDescription>
                            Your own shortcode credentials. Secrets are
                            encrypted and never shown again.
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
                                                        : 'Daraja consumer key'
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
                                                        : 'Daraja consumer secret'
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
                                                        : 'The passkey shown in Daraja'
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
                                            ? 'M-Pesa is connected for rent STK.'
                                            : 'Add all three credentials once; later saves can leave them blank.'}
                                    </div>

                                    <div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {processing
                                                ? 'Saving…'
                                                : 'Save M-Pesa credentials'}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
