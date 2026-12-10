const cacheName = 'feria-uth-public-v1';
const offlinePath = '/sin-conexion.html';

self.addEventListener('install', event => {
    event.waitUntil(caches.open(cacheName).then(cache => cache.add(offlinePath)));
});

self.addEventListener('activate', event => {
    event.waitUntil(caches.keys().then(names => Promise.all(
        names.filter(name => name.startsWith('feria-uth-public-') && name !== cacheName)
            .map(name => caches.delete(name))
    )));
});

self.addEventListener('fetch', event => {
    const request = event.request;
    if (request.method !== 'GET' || request.mode !== 'navigate'
        || new URL(request.url).origin !== self.location.origin) return;

    event.respondWith(fetch(request).catch(async () => (
        await caches.match(offlinePath, { cacheName }) || Response.error()
    )));
});
