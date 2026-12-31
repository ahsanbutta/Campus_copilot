// Campus Copilot — sw.js (Phase 3 Installable PWA + Push Notifications)
var CACHE_NAME = 'campus-copilot-v3';
var STATIC_ASSETS = [
    'assets/style.css',
    'assets/theme-init.js',
    'assets/ui.js',
    'assets/layout.js',
    'assets/notifications.js',
    'assets/alarm.wav',
    'assets/icon-192.png'
];

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(CACHE_NAME).then(function (cache) {
            return cache.addAll(STATIC_ASSETS).catch(function () {});
        })
    );
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(
                keys.filter(function (k) { return k !== CACHE_NAME; })
                    .map(function (k) { return caches.delete(k); })
            );
        }).then(function () { return self.clients.claim(); })
    );
});

// Network-first for PHP pages; cache-first for static assets
self.addEventListener('fetch', function (event) {
    if (event.request.method !== 'GET') return;
    var url = new URL(event.request.url);
    if (url.pathname.indexOf('/assets/') !== -1) {
        event.respondWith(
            caches.match(event.request).then(function (cached) {
                return cached || fetch(event.request);
            })
        );
    }
});

// Standard Web Push handler
self.addEventListener('push', function (event) {
    var payload = { title: 'Campus Copilot', body: 'You have a new campus alert.', url: 'notifications.php' };
    try {
        if (event.data) {
            var parsed = event.data.json();
            if (parsed.title) payload.title = parsed.title;
            if (parsed.body) payload.body = parsed.body;
            if (parsed.url) payload.url = parsed.url;
        }
    } catch (e) {
        if (event.data) payload.body = event.data.text();
    }
    event.waitUntil(
        self.registration.showNotification(payload.title, {
            body: payload.body,
            icon: 'assets/icon-192.png',
            badge: 'assets/icon-192.png',
            data: { url: payload.url }
        })
    );
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    var targetUrl = (event.notification.data && event.notification.data.url) || 'notifications.php';
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clients) {
            for (var i = 0; i < clients.length; i++) {
                if ('focus' in clients[i]) {
                    clients[i].navigate(targetUrl);
                    return clients[i].focus();
                }
            }
            if (self.clients.openWindow) {
                return self.clients.openWindow(targetUrl);
            }
        })
    );
});
