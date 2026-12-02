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
import { update as updatePaymentDetails } from '@/routes/tenant/payments/setup';

type Props = {
    organization: { id: number; name: string; slug: string };
    payment_details: {
        paybill_number: string | null;
        account_reference: string | null;
        till_number: string | null;
        notes: string | null;
    };
    stk_available: boolean;
};

export default function SimplePaymentSetup({
    payment_details,
    stk_available,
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
                                                : 'Pay now is off until the platform M-Pesa shortcode is configured. Tenants can still pay using the details above.'}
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
            </div>
        </>
    );
}
