// No fetch handler or page caching. This worker only handles Web Push.
self.addEventListener('install', event => event.waitUntil(self.skipWaiting()));
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));

function destination(path) {
    return typeof path === 'string' && /^(?:\/(?:vendor|company|delivery)\/orders\/\d+\/edit|\/account#order-push)$/.test(path)
        ? path : '/';
}

self.addEventListener('push', event => {
    let data;
    try { data = event.data?.json(); } catch { data = null; }
    event.waitUntil(self.registration.showNotification(data?.title || 'سوق غزة', {
        body: data?.body || 'لديك تحديث جديد على الطلبات.',
        lang: 'ar',
        dir: 'rtl',
        icon: '/images/souq-192.webp',
        tag: data?.tag || 'souq',
        renotify: true,
        data: { url: destination(data?.url) },
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    const url = new URL(destination(event.notification.data?.url), self.location.origin).href;
    event.waitUntil((async () => {
        const pages = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const open = pages.find(page => page.url === url);
        if (open) return open.focus();
        return self.clients.openWindow(url);
    })());
});
