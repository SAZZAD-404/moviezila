// Service Worker for PWA
const CACHE_NAME = 'moviezilla-v1';
const urlsToCache = [
    '/',
    '/index.html',
    '/manifest.json',
    // Add other static assets
];

self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            // addAll() is all-or-nothing: a single missing asset would abort the
            // whole install, so cache each entry independently and log failures.
            .then(cache => Promise.all(urlsToCache.map(url =>
                cache.add(url).catch(err => {
                    console.error(`[SW] Failed to pre-cache ${url}:`, err);
                })
            )))
            .catch(err => {
                console.error('[SW] Install failed while opening cache:', err);
                throw err;
            })
    );
});

self.addEventListener('fetch', event => {
    event.respondWith(
        caches.match(event.request)
            .catch(err => {
                console.error('[SW] Cache lookup failed:', err);
                return undefined;
            })
            .then(response => response || fetch(event.request))
            .catch(err => {
                console.error(`[SW] Request failed for ${event.request.url}:`, err);
                return new Response('Network error: this resource is unavailable offline.', {
                    status: 503,
                    statusText: 'Service Unavailable',
                    headers: { 'Content-Type': 'text/plain' }
                });
            })
    );
});
