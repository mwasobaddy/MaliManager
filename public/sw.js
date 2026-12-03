/*
 * Minimal service worker: no asset caching, only the offline-payment replay
 * queue. The page mirrors queued cash payments into IndexedDB and asks for a
 * background sync; this worker posts them when the browser regains
 * connectivity, even if no tab is focused. The page's online listener is the
 * fallback where Background Sync is unavailable.
 */
const DB_NAME = 'mali-offline';
const DB_STORE = 'payments';
const SYNC_TAG = 'mali-offline-payments';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('sync', (event) => {
    if (event.tag === SYNC_TAG) {
        event.waitUntil(replay());
    }
});

function openDatabase() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, 1);

        request.onupgradeneeded = () => {
            request.result.createObjectStore(DB_STORE, { keyPath: 'client_uuid' });
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

function allItems(db) {
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(DB_STORE, 'readonly');
        const request = transaction.objectStore(DB_STORE).getAll();
        request.onsuccess = () => resolve(request.result || []);
        request.onerror = () => reject(request.error);
    });
}

function deleteItem(db, clientUuid) {
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(DB_STORE, 'readwrite');
        transaction.objectStore(DB_STORE).delete(clientUuid);
        transaction.oncomplete = () => resolve();
        transaction.onerror = () => reject(transaction.error);
    });
}

async function replay() {
    const db = await openDatabase();
    const items = await allItems(db);

    for (const item of items) {
        const response = await fetch('/payments', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': item.csrf_token || '',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(item),
        });

        if (response.ok || response.status === 422) {
            await deleteItem(db, item.client_uuid);
        }
    }

    db.close();

    const clients = await self.clients.matchAll({ type: 'window' });
    clients.forEach((client) =>
        client.postMessage({ type: 'offline-payments-synced' }),
    );
}
