/* C F Trading ENT POS — Service Worker
   Caches static assets for fast app startup. API calls always go to the network.
   (The PHP server runs on the shop PC, so "offline" isn't a real scenario —
    this worker exists for PWA installability and instant cold-starts.) */
const CACHE = 'cfpos-v1';
const ASSETS = [
  './assets/css/bootstrap.min.css',
  './assets/css/bootstrap-icons.css',
  './assets/js/bootstrap.bundle.min.js',
  './assets/icon-192.png',
  './assets/icon-512.png',
  './assets/cf-trading-ent-logo.jpeg'
];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(ASSETS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys().then(keys => Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url);

  // Never cache the API or the app pages themselves — always live
  if (url.pathname.startsWith('/api/') || url.pathname.endsWith('.html') || url.pathname.endsWith('.php')) {
    return; // let the browser go straight to network
  }

  // Static assets: cache-first, refresh in background
  if (url.pathname.startsWith('/assets/')) {
    e.respondWith(
      caches.match(e.request).then((cached) => {
        const fetchPromise = fetch(e.request).then((res) => {
          if (res.ok) {
            const copy = res.clone();
            caches.open(CACHE).then(c => c.put(e.request, copy));
          }
          return res;
        }).catch(() => cached);
        return cached || fetchPromise;
      })
    );
  }
});
