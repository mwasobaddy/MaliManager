import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Save, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import {
    index as paymentsIndexRoute,
    resolve as resolveLeasesRoute,
    store as storePaymentRoute,
    update as updatePaymentRoute,
} from '@/routes/tenant/payments';

/** Debounce so a fast typist issues one request, not one per keystroke. */
const SEARCH_DEBOUNCE_MS = 350;

type LeaseCandidate = {
    id: number;
    name: string;
    unit: string | null;
    property: string | null;
    phone: string | null;
    rent: string | null;
};

type Payment = {
    id: number;
    lease_id: number | null;
    lease_name: string | null;
    amount: string | number | null;
    currency: string | null;
    paid_on: string | null;
    period_start: string | null;
    period_end: string | null;
    method: string | null;
    reference: string | null;
    status: string | null;
    notes: string | null;
};

type Props = {
    payment: Payment | null;
};

export default function PaymentForm({ payment }: Props) {
    const { context } = usePage().props;
    const canManagePayments = (context?.permissions ?? []).includes(
        'payment.manage',
    );

    const form = useForm<{
        lease_id: string;
        amount: string;
        currency: string;
        paid_on: string;
        period_start: string;
        period_end: string;
        method: string;
        reference: string;
        status: string;
        notes: string;
    }>({
        lease_id: payment?.lease_id ? String(payment.lease_id) : '',
        amount: payment?.amount != null ? String(payment.amount) : '',
        currency: payment?.currency ?? 'KES',
        paid_on: payment?.paid_on ?? new Date().toISOString().slice(0, 10),
        period_start: payment?.period_start ?? '',
        period_end: payment?.period_end ?? '',
        method: payment?.method ?? 'cash',
        reference: payment?.reference ?? '',
        status: payment?.status ?? 'received',
        notes: payment?.notes ?? '',
    });

    // Resolve-don't-select: the caretaker types a name, unit, phone or
    // M-Pesa ref and picks the active lease, instead of needing a lease id.
    const [draft, setDraft] = useState(payment?.lease_name ?? '');
    const [candidates, setCandidates] = useState<LeaseCandidate[]>([]);
    const [searching, setSearching] = useState(false);
    const [selectedName, setSelectedName] = useState<string | null>(
        payment?.lease_id
            ? (payment?.lease_name ?? `Lease #${payment.lease_id}`)
            : null,
    );
    const firstRender = useRef(true);

    function searchLeases(value: string) {
        setSearching(true);

        fetch(resolveLeasesRoute({ query: { search: value } }).url, {
            headers: { Accept: 'application/json' },
        })
            .then((response) => response.json())
            .then((rows: LeaseCandidate[]) => setCandidates(rows))
            .catch(() => setCandidates([]))
            .finally(() => setSearching(false));
    }

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;

            return;
        }

        if (draft.trim() === '') {
            return;
        }

        const timer = window.setTimeout(() => {
            searchLeases(draft.trim());
        }, SEARCH_DEBOUNCE_MS);

        return () => window.clearTimeout(timer);
    }, [draft]);

    function pick(candidate: LeaseCandidate) {
        form.setData('lease_id', String(candidate.id));
        setSelectedName(candidate.name);
        setCandidates([]);
        setDraft('');
    }

    function changeLease() {
        form.setData('lease_id', '');
        setSelectedName(null);
        setDraft('');
        setCandidates([]);
    }

    const submit = () => {
        if (payment) {
            form.put(updatePaymentRoute({ payment: payment.id }).url);
        } else {
            form.post(storePaymentRoute().url);
        }
    };

    return (
        <>
            <Head title={payment ? 'Edit payment' : 'Record payment'} />

            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4">
                <Heading
                    level="h1"
                    variant="small"
                    title={payment ? 'Edit payment' : 'Record payment'}
                    description="Find who paid — the lease resolves itself from a name, unit, phone or M-Pesa reference."
                />

                <Card>
                    <CardHeader>
                        <CardTitle>Payment details</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-2 md:col-span-2">
                            <Label>Who paid</Label>
                            {selectedName ? (
                                <div className="flex items-center justify-between gap-2 rounded-lg border border-border-strong bg-muted/40 px-3 py-2">
                                    <span className="text-sm font-medium">
                                        {selectedName}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={changeLease}
                                    >
                                        Change
                                    </Button>
                                </div>
                            ) : (
                                <>
                                    <div className="relative">
                                        <Search className="pointer-events-none absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                                        <Input
                                            value={draft}
                                            onChange={(e) => {
                                                setDraft(e.target.value);

                                                if (
                                                    e.target.value.trim() === ''
                                                ) {
                                                    setCandidates([]);
                                                }
                                            }}
                                            placeholder="Tenant, unit, phone or M-Pesa ref…"
                                            aria-label="Find the lease"
                                            className="pr-3 pl-9"
                                        />
                                    </div>
                                    {searching && (
                                        <p className="text-xs text-muted-foreground">
                                            Searching…
                                        </p>
                                    )}
                                    {candidates.length > 0 && (
                                        <ul className="divide-y rounded-lg border border-border-strong">
                                            {candidates.map((candidate) => (
                                                <li key={candidate.id}>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            pick(candidate)
                                                        }
                                                        className="flex w-full flex-col gap-0.5 px-3 py-2 text-left hover:bg-muted/60"
                                                    >
                                                        <span className="text-sm font-medium">
                                                            {candidate.name}
                                                        </span>
                                                        <span className="text-xs text-muted-foreground">
                                                            {[
                                                                candidate.unit,
                                                                candidate.property,
                                                                candidate.phone,
                                                                candidate.rent
                                                                    ? `${candidate.rent} / mo`
                                                                    : null,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' · ')}
                                                        </span>
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </>
                            )}
                            <InputError message={form.errors.lease_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Amount</Label>
                            <Input
                                type="number"
                                min="0"
                                step="0.01"
                                value={form.data.amount}
                                onChange={(e) =>
                                    form.setData('amount', e.target.value)
                                }
                            />
                            <InputError message={form.errors.amount} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Method</Label>
                            <Select
                                value={form.data.method}
                                onValueChange={(v) => form.setData('method', v)}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {[
                                        'cash',
                                        'mpesa',
                                        'bank',
                                        'cheque',
                                        'card',
                                        'other',
                                    ].map((m) => (
                                        <SelectItem
                                            key={m}
                                            value={m}
                                            className="capitalize"
                                        >
                                            {m}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.method} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Paid on</Label>
                            <Input
                                type="date"
                                value={form.data.paid_on}
                                onChange={(e) =>
                                    form.setData('paid_on', e.target.value)
                                }
                            />
                            <InputError message={form.errors.paid_on} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Reference</Label>
                            <Input
                                value={form.data.reference}
                                onChange={(e) =>
                                    form.setData('reference', e.target.value)
                                }
                                placeholder="M-Pesa code, receipt no…"
                            />
                            <InputError message={form.errors.reference} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Status</Label>
                            <Select
                                value={form.data.status}
                                onValueChange={(v) => form.setData('status', v)}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {['received', 'pending', 'refunded'].map(
                                        (s) => (
                                            <SelectItem
                                                key={s}
                                                value={s}
                                                className="capitalize"
                                            >
                                                {s}
                                            </SelectItem>
                                        ),
                                    )}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.status} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Currency</Label>
                            <Input
                                maxLength={3}
                                value={form.data.currency}
                                onChange={(e) =>
                                    form.setData(
                                        'currency',
                                        e.target.value.toUpperCase(),
                                    )
                                }
                            />
                            <InputError message={form.errors.currency} />
                        </div>

                        <details className="grid gap-2 md:col-span-2">
                            <summary className="cursor-pointer text-sm font-medium text-muted-foreground">
                                More — period and notes
                            </summary>
                            <div className="grid gap-4 pt-2 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Period start (optional)</Label>
                                    <Input
                                        type="date"
                                        value={form.data.period_start}
                                        onChange={(e) =>
                                            form.setData(
                                                'period_start',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.period_start}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label>Period end (optional)</Label>
                                    <Input
                                        type="date"
                                        value={form.data.period_end}
                                        onChange={(e) =>
                                            form.setData(
                                                'period_end',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.period_end}
                                    />
                                </div>

                                <div className="grid gap-2 md:col-span-2">
                                    <Label>Notes</Label>
                                    <Textarea
                                        rows={3}
                                        value={form.data.notes}
                                        onChange={(e) =>
                                            form.setData(
                                                'notes',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={form.errors.notes} />
                                </div>
                            </div>
                        </details>
                    </CardContent>
                </Card>

                <div className="flex gap-2">
                    {canManagePayments && (
                        <Button asChild variant="outline">
                            <Link href={paymentsIndexRoute().url}>
                                Back to payments
                            </Link>
                        </Button>
                    )}
                    <Button onClick={submit} disabled={form.processing}>
                        <Save className="size-4" />
                        {payment ? 'Save changes' : 'Record payment'}
                    </Button>
                </div>
            </div>
        </>
    );
}

PaymentForm.layout = {
    breadcrumbs: [
        {
            title: 'Payments',
            href: paymentsIndexRoute(),
        },
        {
            title: 'Payment',
        },
    ],
};
