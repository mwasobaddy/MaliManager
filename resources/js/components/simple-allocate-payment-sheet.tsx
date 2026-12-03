import { useForm } from '@inertiajs/react';
import { Search } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import {
    allocate as allocatePayment,
    resolve as resolveLeasesRoute,
} from '@/routes/tenant/payments';

const SEARCH_DEBOUNCE_MS = 350;

type LeaseCandidate = {
    id: number;
    name: string;
    unit: string | null;
    property: string | null;
    phone: string | null;
    rent: string | null;
};

export type UnmatchedPayment = {
    id: number;
    amount: string;
    currency: string;
    reference: string | null;
    paid_on: string | null;
};

type Props = {
    payment: UnmatchedPayment;
    open: boolean;
    onClose: () => void;
};

export function SimpleAllocatePaymentSheet({ payment, open, onClose }: Props) {
    const t = useT();
    const form = useForm({ lease_id: '' });
    const [draft, setDraft] = useState('');
    const [candidates, setCandidates] = useState<LeaseCandidate[]>([]);
    const [searching, setSearching] = useState(false);
    const [selectedName, setSelectedName] = useState<string | null>(null);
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

    function submit(event: FormEvent) {
        event.preventDefault();

        form.post(allocatePayment(payment.id).url, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <ResponsiveOverlay
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
            title={t('sheet.allocate')}
            description={t('sheet.allocate_hint')}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing
                                ? t('sheet.allocating')
                                : t('common.allocate'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'simple-allocate-form',
                            disabled: form.processing || !form.data.lease_id,
                        },
                    ]}
                />
            }
        >
            <form
                id="simple-allocate-form"
                onSubmit={submit}
                className="space-y-4 pb-4"
            >
                <div className="rounded-xl border border-border bg-muted/40 p-4">
                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        M-Pesa receipt
                    </p>
                    <p className="mt-1 text-lg font-semibold tabular-nums">
                        {formatMoney(payment.amount, payment.currency)}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {payment.reference ?? 'No reference'}
                        {payment.paid_on ? ` · ${payment.paid_on}` : ''}
                    </p>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="allocate-search">Tenant</Label>
                    {selectedName ? (
                        <div className="flex items-center justify-between gap-3 rounded-lg border border-border px-3 py-2">
                            <span className="text-sm font-medium">
                                {selectedName}
                            </span>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => {
                                    form.setData('lease_id', '');
                                    setSelectedName(null);
                                }}
                            >
                                Change
                            </Button>
                        </div>
                    ) : (
                        <>
                            <div className="relative">
                                <Search className="pointer-events-none absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                                <Input
                                    id="allocate-search"
                                    value={draft}
                                    onChange={(event) => {
                                        setDraft(event.target.value);

                                        if (event.target.value.trim() === '') {
                                            setCandidates([]);
                                        }
                                    }}
                                    placeholder="Tenant, unit, phone or M-Pesa ref…"
                                    className="pl-9"
                                    autoFocus
                                />
                            </div>
                            {searching && (
                                <p className="text-xs text-muted-foreground">
                                    Searching…
                                </p>
                            )}
                            {candidates.length > 0 && (
                                <ul className="divide-y divide-border overflow-hidden rounded-lg border border-border">
                                    {candidates.map((candidate) => (
                                        <li key={candidate.id}>
                                            <button
                                                type="button"
                                                onClick={() => pick(candidate)}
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
            </form>
        </ResponsiveOverlay>
    );
}
