/*
 * Ravion DPR service worker.
 *
 * Only public, non-personal files are cached: the no-signal page, the icons
 * and the versioned CSS/JS build. ERP pages and data always come from the
 * server, so an engineer never sees old figures and nothing about a project
 * stays in the cache of a shared phone.
 */
const CACHE_NAME = 'ravion-dpr-v2';
const OFFLINE_URL = '/offline.html';
const PRECACHE = [OFFLINE_URL, '/pwa/icons/icon-192.png'];
const MAX_ENTRIES = 40;

self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(cache => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys()
            .then(names => Promise.all(
                names
                    .filter(name => name.startsWith('ravion-dpr-') && name !== CACHE_NAME)
                    .map(name => caches.delete(name))
            ))
            .then(() => self.clients.claim())
    );
});

async function buildAsset(request) {
    const cache = await caches.open(CACHE_NAME);
    const cached = await cache.match(request);

    if (cached) return cached;

    const response = await fetch(request);

    if (response.ok) {
        await cache.put(request, response.clone());

        // Old builds are never requested again, so drop the oldest ones.
        const builds = (await cache.keys())
            .filter(key => new URL(key.url).pathname.startsWith('/build/'));

        await Promise.all(
            builds
                .slice(0, Math.max(0, builds.length - MAX_ENTRIES))
                .map(key => cache.delete(key))
        );
    }

    return response;
}

self.addEventListener('fetch', event => {
    const { request } = event;
    const url = new URL(request.url);

    // Form submissions go straight to the network, untouched.
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL))
        );
        return;
    }

    if (url.pathname.startsWith('/build/assets/')) {
        event.respondWith(buildAsset(request));
        return;
    }

    if (url.pathname.startsWith('/pwa/icons/')) {
        event.respondWith(
            fetch(request).catch(() => caches.match(request))
        );
    }
});
