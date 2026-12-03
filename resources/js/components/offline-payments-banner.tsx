import { RefreshCw, WifiOff } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { usePendingPayments } from '@/lib/offline-payments';

/**
 * The visible half of offline cash: what is waiting, and one button to send
 * it. Mounted in the Simple shell so it shows on Home, Today and Money.
 */
export function OfflinePaymentsBanner() {
    const t = useT();
    const { items, count, syncing, syncNow } = usePendingPayments();

    if (count === 0) {
        return null;
    }

    return (
        <div className="rounded-xl border border-status-warning-bg bg-status-warning-bg p-3 text-sm text-status-warning-fg">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex min-w-0 items-start gap-2">
                    <WifiOff className="mt-0.5 size-4 shrink-0" />
                    <div className="min-w-0">
                        <p className="font-medium">
                            {t('offline.pending_title', { count }, count)}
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
                        className={syncing ? 'size-4 animate-spin' : 'size-4'}
                    />
                    {syncing ? t('offline.syncing') : t('offline.sync_now')}
                </Button>
            </div>

            <ul className="mt-2 divide-y divide-status-warning-fg/10">
                {items.slice(0, 3).map((item) => (
                    <li
                        key={item.client_uuid}
                        className="flex items-center justify-between gap-3 py-1.5 text-xs"
                    >
                        <span className="min-w-0 truncate">
                            {item.tenant_name}
                            {item.unit_name ? ` · ${item.unit_name}` : ''}
                        </span>
                        <span className="shrink-0 font-medium tabular-nums">
                            {formatMoney(item.amount, item.currency)}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
