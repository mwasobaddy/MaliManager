import { router } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';

/**
 * Cash payments recorded without a connection wait here until the server
 * accepts them. Every item carries a client UUID, so a replay (or a double
 * tap) resolves to the same payment on the server instead of double-posting.
 *
 * localStorage is the page's fast, synchronous view. The same rows are
 * mirrored to IndexedDB so the service worker can replay them from a
 * background-sync event when no tab is focused.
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
    created_by: number;
    csrf_token: string;
    tenant_name: string;
    unit_name: string | null;
    property_name: string | null;
    created_at: string;
    last_error: string | null;
    failed_at: string | null;
};

export type PendingDisplay = Pick<
    PendingPayment,
    'tenant_name' | 'unit_name' | 'property_name' | 'created_by'
>;

const STORAGE_KEY = 'mali.offline-payments.v1';
const CHANGED_EVENT = 'mali:offline-payments-changed';
const DB_NAME = 'mali-offline';
const DB_STORE = 'payments';
const SW_SYNC_TAG = 'mali-offline-payments';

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

function csrfToken(): string {
    return (
        document
            .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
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
    display: PendingDisplay,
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
        csrf_token: csrfToken(),
        recorded_offline_at:
            payload.recorded_offline_at ?? new Date().toISOString(),
        host: host(),
        created_at: new Date().toISOString(),
        last_error: null,
        failed_at: null,
    };

    writeAll([...readAll(), pending]);
    void mirrorToIndexedDb(pending);
    void requestBackgroundSync();

    return pending;
}

function updatePending(
    clientUuid: string,
    patch: Partial<PendingPayment>,
): PendingPayment | null {
    let updated: PendingPayment | null = null;

    writeAll(
        readAll().map((item) => {
            if (item.client_uuid !== clientUuid) {
                return item;
            }

            updated = { ...item, ...patch };
            void mirrorToIndexedDb(updated);

            return updated;
        }),
    );

    return updated;
}

/**
 * Correct the fields a validation failure can be about, clear the failure
 * mark and ask for another sync.
 */
export function repairPendingPayment(
    clientUuid: string,
    patch: Partial<
        Pick<PendingPayment, 'amount' | 'method' | 'reference' | 'paid_on'>
    >,
): PendingPayment | null {
    const updated = updatePending(clientUuid, {
        ...patch,
        failed_at: null,
        last_error: null,
    });

    void requestBackgroundSync();

    return updated;
}

export function discardPending(clientUuid: string): void {
    writeAll(readAll().filter((item) => item.client_uuid !== clientUuid));
    void deleteFromIndexedDb(clientUuid);
}

export function clearFailed(): void {
    writeAll(
        readAll().map((item) => {
            const updated = {
                ...item,
                last_error: null,
                failed_at: null,
            };
            void mirrorToIndexedDb(updated);

            return updated;
        }),
    );
}

function requestBackgroundSync(): void {
    if (!('serviceWorker' in navigator)) {
        return;
    }

    void navigator.serviceWorker.ready
        .then((registration) => {
            const sync = (
                registration as ServiceWorkerRegistration & {
                    sync?: { register: (tag: string) => Promise<void> };
                }
            ).sync;

            return sync?.register(SW_SYNC_TAG);
        })
        .catch(() => undefined);
}

function openDatabase(): Promise<IDBDatabase | null> {
    return new Promise((resolve) => {
        if (typeof indexedDB === 'undefined') {
            resolve(null);

            return;
        }

        const request = indexedDB.open(DB_NAME, 1);

        request.onupgradeneeded = () => {
            request.result.createObjectStore(DB_STORE, {
                keyPath: 'client_uuid',
            });
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => resolve(null);
    });
}

async function mirrorToIndexedDb(item: PendingPayment): Promise<void> {
    const db = await openDatabase();

    if (db === null) {
        return;
    }

    await new Promise<void>((resolve) => {
        const transaction = db.transaction(DB_STORE, 'readwrite');
        transaction.objectStore(DB_STORE).put(item);
        transaction.oncomplete = () => resolve();
        transaction.onerror = () => resolve();
    });
    db.close();
}

async function deleteFromIndexedDb(clientUuid: string): Promise<void> {
    const db = await openDatabase();

    if (db === null) {
        return;
    }

    await new Promise<void>((resolve) => {
        const transaction = db.transaction(DB_STORE, 'readwrite');
        transaction.objectStore(DB_STORE).delete(clientUuid);
        transaction.oncomplete = () => resolve();
        transaction.onerror = () => resolve();
    });
    db.close();
}

/**
 * Replay the current host's queue in order. Rows already marked failed are
 * skipped until the user retries them. Validation failures stay in the queue
 * with their reason; network and server failures stay pending for the next
 * online event or manual sync.
 */
export async function syncPendingPayments(): Promise<{
    synced: number;
    remaining: number;
}> {
    if (syncing || typeof window === 'undefined' || !navigator.onLine) {
        return { synced: 0, remaining: readPendingPayments().length };
    }

    const items = readPendingPayments().filter(
        (item) => item.failed_at === null,
    );

    if (items.length === 0) {
        return { synced: 0, remaining: readPendingPayments().length };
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
                        'X-CSRF-TOKEN': item.csrf_token || csrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(item),
                });

                if (response.ok) {
                    discardPending(item.client_uuid);
                    synced++;
                } else if (response.status === 422) {
                    const data = (await response.json()) as {
                        errors?: Record<string, string | string[]>;
                    };
                    const first = Object.values(data.errors ?? {})[0];
                    updatePending(item.client_uuid, {
                        failed_at: new Date().toISOString(),
                        last_error: Array.isArray(first)
                            ? (first[0] ?? 'The payment was rejected.')
                            : (first ?? 'The payment was rejected.'),
                    });
                } else {
                    updatePending(item.client_uuid, {
                        last_error: `The server returned ${response.status}.`,
                    });
                }
            } catch {
                updatePending(item.client_uuid, {
                    last_error: 'The network is unavailable.',
                });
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

    const retryFailed = useCallback(async () => {
        clearFailed();
        refresh();

        return syncNow();
    }, [refresh, syncNow]);

    useEffect(() => {
        const onChanged = () => refresh();
        const onOnline = () => {
            void syncNow();
        };
        const onBackgroundSync = (event: MessageEvent) => {
            if (event.data?.type === 'offline-payments-synced') {
                refresh();
                router.reload();
            }
        };

        window.addEventListener(CHANGED_EVENT, onChanged);
        window.addEventListener('online', onOnline);
        navigator.serviceWorker?.addEventListener('message', onBackgroundSync);

        return () => {
            window.removeEventListener(CHANGED_EVENT, onChanged);
            window.removeEventListener('online', onOnline);
            navigator.serviceWorker?.removeEventListener(
                'message',
                onBackgroundSync,
            );
        };
    }, [refresh, syncNow]);

    return {
        items,
        pending: items.filter((item) => item.failed_at === null),
        failed: items.filter((item) => item.failed_at !== null),
        count: items.length,
        syncing: isSyncing,
        syncNow,
        retryFailed,
        discard: discardPending,
    };
}
