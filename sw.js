/* SpringHire service worker: push notifications (job alerts, applicant alerts) and an offline page. */
self.addEventListener('push', function (event) {
  let data = {};
  if (event.data) { try { data = event.data.json(); } catch (_) { data = { title: 'SpringHire', body: event.data.text() }; } }
  const title = data.title || 'SpringHire';
  event.waitUntil(self.registration.showNotification(title, {
    body: data.body || 'You have a new update.',
    icon: data.icon || '/images/favicon-192.png',
    badge: data.badge || '/images/favicon-192.png',
    tag: data.tag || 'springhire-' + Date.now(),
    data: { url: data.url || '/jobs' }
  }));
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  const target = (event.notification.data && event.notification.data.url) || '/';
  event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    for (const c of list) {
      if (c.url.indexOf(self.location.origin) === 0 && 'focus' in c) { c.navigate(target); return c.focus(); }
    }
    if (clients.openWindow) return clients.openWindow(target);
  }));
});

const OFFLINE = 'springhire-offline-v1';
self.addEventListener('install', function (event) {
  event.waitUntil(caches.open(OFFLINE).then((c) => c.addAll(['/offline.html'])).catch(() => null));
  self.skipWaiting();
});
self.addEventListener('activate', function (event) {
  event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k.startsWith('springhire-offline-') && k !== OFFLINE).map((k) => caches.delete(k)))).then(() => clients.claim()));
});
/* Only plain page loads; forms, payments and logins always go straight to the network. */
self.addEventListener('fetch', function (event) {
  if (event.request.mode !== 'navigate' || event.request.method !== 'GET') return;
  event.respondWith(fetch(event.request).catch(() => caches.match('/offline.html')));
});
