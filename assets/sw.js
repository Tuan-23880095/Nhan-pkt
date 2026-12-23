// Giữ sẵn giao diện để mở nhanh. Dữ liệu luôn lấy từ máy chủ, không lưu trên máy vì có thông tin cán bộ.
const KHO = `nhan-kt-${PB}`;
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((k) => Promise.all(k.filter((x) => x.startsWith('nhan-kt-') && x !== KHO).map((x) => caches.delete(x)))).then(() => clients.claim())));
self.addEventListener('fetch', (e) => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin || !u.pathname.startsWith(`${GOC}assets/`)) return;
  e.respondWith(caches.open(KHO).then(async (k) => {
    const co = await k.match(e.request);
    if (co) return co;
    const r = await fetch(e.request);
    if (r.ok) k.put(e.request, r.clone());
    return r;
  }));
});
