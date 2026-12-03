import { router } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';

/**
 * Cash payments recorded without a connection wait here until the server
 * accepts them. Every item carries a client UUID, so a replay (or a double
 * tap) resolves to the same payment on the server instead of double-posting.
 */
export type OfflinePaymentPayload = {
    client_uuid: string;
    lease_id: number | string;
    amount: string;
    currency: string;
    paid_on: string;
    period_start: string | null;
    period_end: string | null;
    method: string;
    reference: string;
    status: string;
    notes: string;
    recorded_offline_at: string | null;
};

export type PendingPayment = OfflinePaymentPayload & {
    host: string;
    tenant_name: string;
    unit_name: string | null;
    property_name: string | null;
    created_at: string;
};

const STORAGE_KEY = 'mali.offline-payments.v1';
const CHANGED_EVENT = 'mali:offline-payments-changed';

let syncing = false;

export function newClientUuid(): string {
    if (typeof crypto !== 'undefined' && 'randomUUID' in crypto) {
        return crypto.randomUUID();
    }

    return `offline-${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

function host(): string {
    return typeof window === 'undefined' ? '' : window.location.host;
}

function readAll(): PendingPayment[] {
    if (typeof window === 'undefined') {
        return [];
    }

    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);

        if (!raw) {
            return [];
        }

        const parsed: unknown = JSON.parse(raw);

        return Array.isArray(parsed)
            ? parsed.filter(
                  (item): item is PendingPayment =>
                      typeof item === 'object' &&
                      item !== null &&
                      typeof (item as PendingPayment).client_uuid === 'string',
              )
            : [];
    } catch {
        return [];
    }
}

function writeAll(items: PendingPayment[]): void {
    window.localStorage.setItem(
        STORAGE_KEY,
        JSON.stringify(items.slice(0, 50)),
    );
    window.dispatchEvent(new Event(CHANGED_EVENT));
}

export function readPendingPayments(): PendingPayment[] {
    return readAll().filter((item) => item.host === host());
}

export function enqueueOfflinePayment(
    payload: OfflinePaymentPayload,
    display: Pick<
        PendingPayment,
        'tenant_name' | 'unit_name' | 'property_name'
    >,
): PendingPayment {
    const existing = readAll().find(
        (item) => item.client_uuid === payload.client_uuid,
    );

    if (existing) {
        return existing;
    }

    const pending: PendingPayment = {
        ...payload,
        ...display,
        recorded_offline_at:
            payload.recorded_offline_at ?? new Date().toISOString(),
        host: host(),
        created_at: new Date().toISOString(),
    };

    writeAll([...readAll(), pending]);

    return pending;
}

function removePending(clientUuid: string): void {
    writeAll(readAll().filter((item) => item.client_uuid !== clientUuid));
}

function csrfToken(): string {
    return (
        document
            .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
}

/**
 * Replay the current host's queue in order. Invalid rows (422) are dropped
 * because they can never succeed; network failures and server errors stay
 * queued for the next attempt.
 */
export async function syncPendingPayments(): Promise<{
    synced: number;
    remaining: number;
}> {
    if (syncing || typeof window === 'undefined' || !navigator.onLine) {
        return { synced: 0, remaining: readPendingPayments().length };
    }

    const items = readPendingPayments();

    if (items.length === 0) {
        return { synced: 0, remaining: 0 };
    }

    syncing = true;
    let synced = 0;

    try {
        for (const item of items) {
            try {
                const response = await fetch('/payments', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(item),
                });

                if (response.ok) {
                    removePending(item.client_uuid);
                    synced++;
                } else if (response.status === 422) {
                    removePending(item.client_uuid);
                }
            } catch {
                // Stay queued; the next online event or manual sync retries.
            }
        }
    } finally {
        syncing = false;
    }

    const remaining = readPendingPayments().length;
    window.dispatchEvent(new Event(CHANGED_EVENT));

    return { synced, remaining };
}

export function usePendingPayments() {
    const [items, setItems] = useState<PendingPayment[]>(() =>
        readPendingPayments(),
    );
    const [isSyncing, setIsSyncing] = useState(syncing);

    const refresh = useCallback(() => {
        setItems(readPendingPayments());
        setIsSyncing(syncing);
    }, []);

    const syncNow = useCallback(async () => {
        setIsSyncing(true);
        const result = await syncPendingPayments();
        refresh();

        if (result.synced > 0) {
            router.reload();
        }

        return result;
    }, [refresh]);

    useEffect(() => {
        const onChanged = () => refresh();
        const onOnline = () => {
            void syncNow();
        };

        window.addEventListener(CHANGED_EVENT, onChanged);
        window.addEventListener('online', onOnline);

        return () => {
            window.removeEventListener(CHANGED_EVENT, onChanged);
            window.removeEventListener('online', onOnline);
        };
    }, [refresh, syncNow]);

    return {
        items,
        count: items.length,
        syncing: isSyncing,
        syncNow,
    };
}
