/* প্যানেলের তথ্য কখনো জমা রাখা হয় না (পুরোনো অর্ডার দেখালে ভুল হবে)। শুধু নেট না থাকলে একটা বার্তা দেখাই। */
const CACHE = 'offline-1';
const PAGE = '/assets/app/offline.html';
self.addEventListener('install', (e) => { e.waitUntil(caches.open(CACHE).then((c) => c.add(new Request(PAGE, { cache: 'reload' })))); self.skipWaiting(); });
self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim())));
self.addEventListener('fetch', (e) => {
  if (e.request.mode !== 'navigate' || e.request.method !== 'GET') return;
  e.respondWith(fetch(e.request).catch(() => caches.match(PAGE)));
});
