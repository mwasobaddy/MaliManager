import { RefreshCw, Trash2, WifiOff } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { usePendingPayments } from '@/lib/offline-payments';

/**
 * The visible half of offline cash: what is waiting, what the server
 * rejected, and the actions to retry or discard. Mounted in the Simple
 * shell so it shows on Home, Today and Money.
 */
export function OfflinePaymentsBanner() {
    const t = useT();
    const { pending, failed, count, syncing, syncNow, retryFailed, discard } =
        usePendingPayments();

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
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={t('offline.discard')}
                                    onClick={() => discard(item.client_uuid)}
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}
