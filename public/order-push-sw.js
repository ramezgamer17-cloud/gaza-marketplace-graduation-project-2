self.addEventListener('install', event => event.waitUntil(self.skipWaiting()));
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));

function destination(path) {
    return typeof path === 'string' && /^(?:\/(?:vendor|company|delivery)\/orders\/\d+\/edit|\/favorites|\/account#order-push)$/.test(path)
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

// Only cache a static, read-only shell and public catalog pictures. Never cache Laravel HTML.
const catalogCache = 'souq-catalog-v1'
self.addEventListener('install', event => {
    event.waitUntil(caches.open(catalogCache).then(cache => cache.add('/offline.html')).catch(() => {}))
})
self.addEventListener('fetch', event => {
    const request = event.request
    const url = new URL(request.url)
    if (url.origin !== self.location.origin || request.method !== 'GET') return
    if (request.mode === 'navigate' && /^\/(?:stores|store\/[^/]+)?\/?$/.test(url.pathname)) {
        event.respondWith(fetch(request).catch(async () => (await caches.match('/offline.html')) || Response.error()))
    } else if (request.destination === 'image' && /^\/(storage|media\/public)\/(products|vendors|categories|demo)\/[\w./-]+\.(webp|jpg|jpeg|png)$/i.test(url.pathname)) {
        event.respondWith((async () => {
            const cache = await caches.open(catalogCache).catch(() => null)
            const hit = await cache?.match(request)
            if (hit) return hit
            const response = await fetch(request)
            if (cache && response.ok && !response.redirected && response.headers.get('content-type')?.startsWith('image/')) {
                try {
                    await cache.put(request, response.clone())
                    const photos = (await cache.keys()).filter(key => !key.url.endsWith('/offline.html'))
                    for (const key of photos.slice(0, -80)) await cache.delete(key)
                } catch { /* Quota limits must not interrupt browsing. */ }
            }
            return response
        })())
    }
})
