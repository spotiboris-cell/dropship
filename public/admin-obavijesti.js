// Obavještenja administracije. Poruka stiže bez podataka, a telefon ih sam uzima iz administracije.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

async function latest() {
    try {
        const response = await fetch('/admin/zadnja-narudzba', { headers: { Accept: 'application/json' }, credentials: 'include' });
        return response.ok ? await response.json() : null;
    } catch {
        return null;
    }
}

self.addEventListener('push', (event) => {
    event.waitUntil(latest().then((order) => self.registration.showNotification(order?.title ?? 'Nova narudžba', {
        body: order?.body ?? 'Otvori administraciju da je vidiš.',
        tag: order?.tag ?? 'narudzba',
        renotify: true,
        icon: '/aplikacija/ikona-192.png',
        badge: '/aplikacija/znacka-96.png',
        data: order?.url ?? '/admin/orders',
    })));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(self.clients.matchAll({ type: 'window' }).then(async (windows) => {
        const open = windows.find((client) => new URL(client.url).pathname.startsWith('/admin'));
        if (!open) {
            return self.clients.openWindow(event.notification.data);
        }
        await open.focus();
        return open.navigate(event.notification.data);
    }));
});
