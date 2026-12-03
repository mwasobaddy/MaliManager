import { Pencil, RefreshCw, Trash2, WifiOff } from 'lucide-react';
import { useState } from 'react';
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
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import {
    
    repairPendingPayment,
    usePendingPayments
} from '@/lib/offline-payments';
import type {PendingPayment} from '@/lib/offline-payments';

/**
 * The visible half of offline cash: what is waiting, what the server
 * rejected, and the actions to retry or discard. Mounted in the Simple
 * shell so it shows on Home, Today and Money.
 */
export function OfflinePaymentsBanner() {
    const t = useT();
    const { pending, failed, count, syncing, syncNow, retryFailed, discard } =
        usePendingPayments();
    const [editing, setEditing] = useState<PendingPayment | null>(null);
    const [draft, setDraft] = useState({
        amount: '',
        method: 'cash',
        reference: '',
        paid_on: '',
    });

    function startEdit(item: PendingPayment) {
        setEditing(item);
        setDraft({
            amount: item.amount,
            method: item.method,
            reference: item.reference,
            paid_on: item.paid_on,
        });
    }

    function saveEdit() {
        if (editing === null) {
            return;
        }

        repairPendingPayment(editing.client_uuid, draft);
        setEditing(null);
        void syncNow();
    }

    if (count === 0) {
        return null;
    }

    return (
        <div className="space-y-2 rounded-xl border border-status-warning-bg bg-status-warning-bg p-3 text-sm text-status-warning-fg">
            {pending.length > 0 && (
                <div>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="flex min-w-0 items-start gap-2">
                            <WifiOff className="mt-0.5 size-4 shrink-0" />
                            <div className="min-w-0">
                                <p className="font-medium">
                                    {t(
                                        'offline.pending_title',
                                        { count: pending.length },
                                        pending.length,
                                    )}
                                </p>
                                <p className="mt-0.5 text-xs opacity-80">
                                    {t('offline.pending_hint')}
                                </p>
                            </div>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={syncing}
                            onClick={() => void syncNow()}
                        >
                            <RefreshCw
                                className={
                                    syncing ? 'size-4 animate-spin' : 'size-4'
                                }
                            />
                            {syncing
                                ? t('offline.syncing')
                                : t('offline.sync_now')}
                        </Button>
                    </div>

                    <ul className="mt-2 divide-y divide-status-warning-fg/10">
                        {pending.slice(0, 3).map((item) => (
                            <li
                                key={item.client_uuid}
                                className="flex items-center justify-between gap-3 py-1.5 text-xs"
                            >
                                <span className="min-w-0 truncate">
                                    {item.tenant_name}
                                    {item.unit_name
                                        ? ` · ${item.unit_name}`
                                        : ''}
                                </span>
                                <span className="shrink-0 font-medium tabular-nums">
                                    {formatMoney(item.amount, item.currency)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {failed.length > 0 && (
                <div className="border-t border-status-warning-fg/20 pt-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="font-medium">
                            {t('offline.failed_title', {
                                count: failed.length,
                            })}
                        </p>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={syncing}
                            onClick={() => void retryFailed()}
                        >
                            <RefreshCw className="size-4" />
                            {t('offline.retry')}
                        </Button>
                    </div>
                    <p className="mt-0.5 text-xs opacity-80">
                        {t('offline.failed_hint')}
                    </p>
                    <ul className="mt-2 space-y-1.5">
                        {failed.map((item) => (
                            <>
                                <li
                                    key={item.client_uuid}
                                    className="flex items-start justify-between gap-2 rounded-lg bg-background/50 px-2 py-1.5 text-xs"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate font-medium">
                                            {item.tenant_name}
                                            {item.unit_name
                                                ? ` · ${item.unit_name}`
                                                : ''}{' '}
                                            ·{' '}
                                            {formatMoney(
                                                item.amount,
                                                item.currency,
                                            )}
                                        </p>
                                        <p className="truncate opacity-80">
                                            {item.last_error ??
                                                t('offline.rejected')}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 items-center">
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            aria-label={t('offline.edit')}
                                            onClick={() => startEdit(item)}
                                        >
                                            <Pencil className="size-4" />
                                        </Button>
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            aria-label={t('offline.discard')}
                                            onClick={() =>
                                                discard(item.client_uuid)
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                </li>

                                {editing?.client_uuid === item.client_uuid && (
                                    <li className="rounded-lg border border-status-warning-fg/20 bg-background/70 p-2">
                                        <div className="grid gap-2">
                                            <div className="grid grid-cols-2 gap-2">
                                                <div className="grid gap-1">
                                                    <Label className="text-xs">
                                                        {t('offline.amount')}
                                                    </Label>
                                                    <Input
                                                        type="number"
                                                        min="0.01"
                                                        step="0.01"
                                                        value={draft.amount}
                                                        onChange={(event) =>
                                                            setDraft({
                                                                ...draft,
                                                                amount: event
                                                                    .target
                                                                    .value,
                                                            })
                                                        }
                                                    />
                                                </div>
                                                <div className="grid gap-1">
                                                    <Label className="text-xs">
                                                        {t('offline.paid_on')}
                                                    </Label>
                                                    <Input
                                                        type="date"
                                                        value={draft.paid_on}
                                                        onChange={(event) =>
                                                            setDraft({
                                                                ...draft,
                                                                paid_on:
                                                                    event.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                </div>
                                            </div>
                                            <div className="grid grid-cols-2 gap-2">
                                                <div className="grid gap-1">
                                                    <Label className="text-xs">
                                                        {t('offline.method')}
                                                    </Label>
                                                    <Select
                                                        value={draft.method}
                                                        onValueChange={(
                                                            value,
                                                        ) =>
                                                            setDraft({
                                                                ...draft,
                                                                method: value,
                                                            })
                                                        }
                                                    >
                                                        <SelectTrigger>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="cash">
                                                                {t(
                                                                    'method.cash',
                                                                )}
                                                            </SelectItem>
                                                            <SelectItem value="mpesa">
                                                                {t(
                                                                    'method.mpesa',
                                                                )}
                                                            </SelectItem>
                                                            <SelectItem value="bank">
                                                                {t(
                                                                    'method.bank',
                                                                )}
                                                            </SelectItem>
                                                            <SelectItem value="other">
                                                                {t(
                                                                    'method.other',
                                                                )}
                                                            </SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                </div>
                                                <div className="grid gap-1">
                                                    <Label className="text-xs">
                                                        {t('offline.reference')}
                                                    </Label>
                                                    <Input
                                                        value={draft.reference}
                                                        onChange={(event) =>
                                                            setDraft({
                                                                ...draft,
                                                                reference:
                                                                    event.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                </div>
                                            </div>
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setEditing(null)
                                                    }
                                                >
                                                    {t('offline.cancel')}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    onClick={saveEdit}
                                                >
                                                    {t('offline.save_retry')}
                                                </Button>
                                            </div>
                                        </div>
                                    </li>
                                )}
                            </>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}
