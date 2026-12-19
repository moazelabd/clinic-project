// Service worker: caches only static files (css/js/fonts/images) for speed.
// Pages and API calls always go to the network, so data is never stale or stored on the phone.
const CACHE = 'ebd-static-v1';
const STATIC = /\/assets\/(css|js|fonts|img|icons)\//;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
    .then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin) return;

  if (STATIC.test(url.pathname)) {
    // stale-while-revalidate for static assets
    e.respondWith(caches.open(CACHE).then(async (c) => {
      const hit = await c.match(req);
      const net = fetch(req).then((r) => { if (r.ok) c.put(req, r.clone()); return r; }).catch(() => hit);
      return hit || net;
    }));
    return;
  }

  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => new Response(
      '<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
      '<body style="font-family:sans-serif;text-align:center;padding:60px 20px;color:#0A2A66">' +
      '<h2>مفيش إنترنت</h2><p>اتأكد من الاتصال وجرب تاني.</p><a href="" style="color:#167A33">إعادة المحاولة</a></body></html>',
      { headers: { 'Content-Type': 'text/html; charset=utf-8' } })));
  }
});
