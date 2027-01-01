/* প্যানেলের তথ্য কখনো জমা রাখা হয় না (পুরোনো অর্ডার দেখালে ভুল হবে)। শুধু নেট না থাকলে একটা বার্তা দেখাই। */
const CACHE = 'offline-1';
const PAGE = '/assets/app/offline.html';
self.addEventListener('install', (e) => { e.waitUntil(caches.open(CACHE).then((c) => c.add(new Request(PAGE, { cache: 'reload' })))); self.skipWaiting(); });
self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim())));
self.addEventListener('fetch', (e) => {
  if (e.request.mode !== 'navigate' || e.request.method !== 'GET') return;
  e.respondWith(fetch(e.request).catch(() => caches.match(PAGE)));
});

/* নতুন অর্ডারের নোটিফিকেশন (app/Services/PhoneNotice.php পাঠায়) */
self.addEventListener('push', (e) => {
  let d = {};
  try { d = e.data.json(); } catch { /* খালি বার্তা */ }
  e.waitUntil(self.registration.showNotification(d.title || 'DNJ IT eCom', {
    body: d.body || '', tag: d.tag, renotify: !!d.tag, icon: '/assets/app/cart-192.png', badge: '/assets/app/badge-96.png', vibrate: [120, 60, 120], data: { url: d.url || '/' },
  }));
});
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = new URL(e.notification.data.url, self.location.origin).href;
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(async (cs) => {
    for (const c of cs) {
      if (!('navigate' in c)) continue;
      try { const w = await c.navigate(url); return (w || c).focus(); } catch { /* ওই জানালা এখন নেওয়া যায় না */ }
    }
    return self.clients.openWindow(url);
  }));
});
