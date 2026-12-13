const CACHE_NAME = 'gov-portal-v2';
const STATIC_ASSETS = [
    '/',
    '/index.php',
    '/style.css',
    '/manifest.json',
    '/assets/government-favicon.svg',
    '/assets/government-touch-icon.png',
    '/assets/icon-192.png',
    '/assets/icon-512.png',
    '/auth.php?mode=login',
];

self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME).then(cache => cache.addAll(STATIC_ASSETS).catch(() => {}))
    );
    self.skipWaiting();
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(keys => Promise.all(
            keys.filter(k => k !== CACHE_NAME).map(k => caches.delete(k))
        ))
    );
    self.clients.claim();
});

self.addEventListener('fetch', event => {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== location.origin) return;

    // API / AJAX — завжди мережа
    if (url.pathname.includes('_ajax') || url.pathname.includes('notifications_ajax')) {
        event.respondWith(fetch(req).catch(() => new Response('', { status: 503 })));
        return;
    }

    // Статика — cache first
    if (/\.(css|js|png|jpg|jpeg|gif|webp|svg|woff2?|ttf)$/i.test(url.pathname)) {
        event.respondWith(
            caches.match(req).then(cached => cached || fetch(req).then(res => {
                const copy = res.clone();
                caches.open(CACHE_NAME).then(c => c.put(req, copy)).catch(() => {});
                return res;
            }))
        );
        return;
    }

    // HTML — network first, fallback cache
    event.respondWith(
        fetch(req).then(res => {
            if (res.ok) {
                const copy = res.clone();
                caches.open(CACHE_NAME).then(c => c.put(req, copy)).catch(() => {});
            }
            return res;
        }).catch(() => caches.match(req))
    );
});

// Push notifications
self.addEventListener('push', event => {
    const data = event.data ? event.data.json() : {};
    const title = data.title || 'Government';
    const options = {
        body: data.body || 'Нове сповіщення',
        icon: data.icon || '/assets/icon-192.png',
        badge: '/assets/icon-192.png',
        data: { url: data.url || '/' },
    };
    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    event.waitUntil(clients.openWindow(event.notification.data.url || '/'));
});
