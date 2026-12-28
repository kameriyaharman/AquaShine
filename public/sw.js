// Staff app shell: makes it installable and opens it on a weak network. Data is never cached.
const CACHE = 'aquashine-shell-v1';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((k) => Promise.all(k.filter((x) => x !== CACHE).map((x) => caches.delete(x)))).then(() => self.clients.claim())));
const keep = (key, r) => {
    if (r.ok) { const copy = r.clone(); caches.open(CACHE).then((c) => c.put(key, copy)); }
    return r;
};
self.addEventListener('fetch', (e) => {
    const u = new URL(e.request.url);
    if (e.request.method !== 'GET' || u.origin !== location.origin) return;
    if (u.pathname.startsWith('/build/')) { // file names change with every build
        e.respondWith(caches.match(e.request).then((hit) => hit || fetch(e.request).then((r) => keep(e.request, r))));
    } else if (e.request.mode === 'navigate') {
        e.respondWith(fetch(e.request).then((r) => keep('/staff', r)).catch(() => caches.match('/staff').then((r) => r || Response.error())));
    }
});
