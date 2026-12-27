/* Service worker for the Cashier PWA — scope is restricted to cashier.html */
const CACHE = 'shelfsense-cashier-v1';
const ASSETS = [
  'assets/css/bootstrap.min.css',
  'assets/css/bootstrap-icons.css',
  'assets/js/bootstrap.bundle.min.js',
  'assets/icon-192.png',
  'assets/icon-512.png',
  'assets/shelfsense-logo.jpeg'
];
self.addEventListener('install',  e => { e.waitUntil(caches.open(CACHE).then(c => c.addAll(ASSETS)).then(() => self.skipWaiting())); });
self.addEventListener('activate', e => { e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k !== CACHE).map(k => caches.delete(k)))).then(() => self.clients.claim())); });
self.addEventListener('fetch', e => {
  const url = new URL(e.request.url);
  if (url.pathname.startsWith('/api/') || url.pathname.endsWith('.html') || url.pathname.endsWith('.php')) return;
  if (url.pathname.startsWith('/assets/')) {
    e.respondWith(caches.match(e.request).then(cached => {
      const net = fetch(e.request).then(r => { if (r.ok) { const c = r.clone(); caches.open(CACHE).then(cs => cs.put(e.request, c)); } return r; }).catch(() => cached);
      return cached || net;
    }));
  }
});
