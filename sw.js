// SIKAWAS Service Worker - Progressive Web App & Offline-First Engine
// Version: sikawas-pwa-v2.0.5

const CACHE_NAME = 'sikawas-cache-v2.0.5';
const DYNAMIC_CACHE = 'sikawas-dynamic-v2.0.5';

// Hanya pre-cache aset publik yang tidak pernah redirect (anti cache-poisoning ERR_FAILED)
const PRECACHE_ASSETS = [
  '/',
  '/index.php',
  '/login.php',
  '/offline.html',
  '/manifest.json',
  '/assets/css/style.css',
  '/assets/css/auth.css',
  '/assets/js/offline-engine.js',
  '/assets/icons/icon-72x72.png',
  '/assets/icons/icon-96x96.png',
  '/assets/icons/icon-128x128.png',
  '/assets/icons/icon-144x144.png',
  '/assets/icons/icon-152x152.png',
  '/assets/icons/icon-192x192.png',
  '/assets/icons/icon-384x384.png',
  '/assets/icons/icon-512x512.png',
  '/assets/icons/apple-touch-icon.png',
  '/favicon.ico',
  'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css',
  'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
  'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js'
];

const MASYARAKAT_PAGES = [
  '/pages/masyarakat/buat_laporan.php',
  '/pages/masyarakat/dashboard.php',
  '/pages/masyarakat/riwayat_laporan.php',
  '/pages/masyarakat/profil.php'
];

// Helper: Pastikan response navigasi tidak memiliki flag redirected=true (mencegah ERR_FAILED di Chrome)
function makeCleanResponse(res) {
  if (!res) return null;
  if (!res.redirected) return res;
  return new Response(res.body, {
    status: res.status,
    statusText: res.statusText,
    headers: new Headers(res.headers)
  });
}

// Helper: Ambil response dari cache secara aman (mengutamakan DYNAMIC_CACHE terbaru)
async function findInCache(req, url) {
  const ignoreSearch = !!url;
  const dynCache = await caches.open(DYNAMIC_CACHE);
  let match = await dynCache.match(req, { ignoreSearch });
  if (!match && url) {
    match = await dynCache.match(url.pathname, { ignoreSearch: true });
  }
  if (match) return makeCleanResponse(match);

  const staticCache = await caches.open(CACHE_NAME);
  match = await staticCache.match(req, { ignoreSearch });
  if (!match && url) {
    match = await staticCache.match(url.pathname, { ignoreSearch: true });
  }
  return makeCleanResponse(match);
}

// Helper: Warm-cache halaman masyarakat setelah user login
async function warmMasyarakatPages() {
  const cache = await caches.open(DYNAMIC_CACHE);
  await Promise.allSettled(
    MASYARAKAT_PAGES.map(async (pageUrl) => {
      try {
        const res = await fetch(pageUrl, { credentials: 'include', cache: 'no-cache' });
        if (res && res.status === 200 && !res.redirected && res.type !== 'opaqueredirect') {
          await cache.put(pageUrl, res.clone());
          console.log('[SIKAWAS SW] Warm-cached:', pageUrl);
        }
      } catch (err) {
        console.warn('[SIKAWAS SW] Gagal warm-cache:', pageUrl, err);
      }
    })
  );
}

// 1. INSTALL EVENT: Pre-cache aset statis publik
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      console.log('[SIKAWAS SW v2.0.5] Pre-caching static assets...');
      return Promise.allSettled(
        PRECACHE_ASSETS.map(async (url) => {
          try {
            const isLocal = url.startsWith('/');
            const res = await fetch(url, isLocal ? { cache: 'no-cache' } : {});
            // Jangan pernah simpan response yang ter-redirect!
            if (res && res.status === 200 && !res.redirected) {
              await cache.put(url, res);
            }
          } catch (err) {
            console.warn('[SIKAWAS SW] Gagal pre-cache:', url, err);
          }
        })
      );
    }).then(() => self.skipWaiting())
  );
});

// 2. ACTIVATE EVENT: Bersihkan semua cache versi lama (termasuk v1.0.0 yang mungkin kena redirect)
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((cacheNames) => {
      return Promise.all(
        cacheNames.map((cache) => {
          if (cache !== CACHE_NAME && cache !== DYNAMIC_CACHE) {
            console.log('[SIKAWAS SW] Menghapus cache lama:', cache);
            return caches.delete(cache);
          }
        })
      );
    }).then(() => self.clients.claim())
  );
});

// 3. MESSAGE EVENT: Terima perintah warm-cache dari offline-engine.js setelah user login
self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'WARM_MASYARAKAT_CACHE') {
    event.waitUntil(warmMasyarakatPages());
  }
});

// 4. FETCH EVENT: Strategi Caching Pintar & Anti-ERR_FAILED
self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);

  // Abaikan non-GET request (form POST, API sync, dll)
  if (req.method !== 'GET') {
    return;
  }

  // Abaikan panggilan API sinkronisasi
  if (url.pathname.includes('/api/')) {
    return;
  }

  // A. STRATEGI UNTUK HALAMAN HTML / NAVIGASI:
  // "Network First (timeout 3.5s jika punya cache), Fallback to Cache, Fallback to Offline Page"
  if (req.mode === 'navigate' || req.headers.get('accept')?.includes('text/html')) {
    event.respondWith((async () => {
      const cachedPage = await findInCache(req, url);

      // Jika browser tahu sedang offline total & cache ada, langsung buka dari cache seketika!
      if (!navigator.onLine && cachedPage) {
        return cachedPage;
      }

      try {
        const controller = new AbortController();
        // Jika sudah punya salinan di cache, beri batas waktu 3.5 detik agar tidak loading lama di sinyal hutan yang lemah
        const timeoutId = cachedPage ? setTimeout(() => controller.abort(), 3500) : null;

        const networkRes = await fetch(req, { signal: controller.signal });
        if (timeoutId) clearTimeout(timeoutId);

        // Hanya simpan ke cache jika 200 OK dan BUKAN hasil redirect (misal bukan redirect ke login.php)
        if (networkRes && networkRes.status === 200 && !networkRes.redirected && networkRes.type !== 'opaqueredirect') {
          const resClone = networkRes.clone();
          const cacheKey = (url.origin === self.location.origin) ? url.pathname : req;
          caches.open(DYNAMIC_CACHE).then((cache) => {
            cache.put(cacheKey, resClone);
          });
        }
        return networkRes;
      } catch (err) {
        // Offline atau koneksi timeout -> gunakan cache yang bersih
        if (cachedPage) {
          return cachedPage;
        }
        // Fallback ke halaman offline.html
        const offlinePage = await findInCache(new Request('/offline.html'), new URL('/offline.html', self.location.origin));
        if (offlinePage) {
          return offlinePage;
        }
        return new Response(
          '<h1>SIKAWAS Offline</h1><p>Anda sedang berada di area tanpa sinyal internet.</p>',
          { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        );
      }
    })());
    return;
  }

  // B. STRATEGI UNTUK CSS & JS LOKAL:
  // "Network First (timeout 2.5s jika punya cache), Fallback to Cache"
  // Supaya perubahan tampilan/perbaikan langsung muncul saat refresh online, namun tetap jalan offline!
  const isSameOrigin = url.origin === self.location.origin;
  if (isSameOrigin && /\.(css|js)$/i.test(url.pathname)) {
    event.respondWith((async () => {
      const cachedCode = await findInCache(req, url);
      if (!navigator.onLine && cachedCode) {
        return cachedCode;
      }
      try {
        const controller = new AbortController();
        const timeoutId = cachedCode ? setTimeout(() => controller.abort(), 2500) : null;
        const networkRes = await fetch(req, { cache: 'no-cache', signal: controller.signal });
        if (timeoutId) clearTimeout(timeoutId);

        if (networkRes && networkRes.status === 200 && !networkRes.redirected) {
          const resClone = networkRes.clone();
          caches.open(DYNAMIC_CACHE).then((cache) => {
            cache.put(url.pathname, resClone);
          });
        }
        return networkRes;
      } catch (err) {
        if (cachedCode) return cachedCode;
        return new Response('', { status: 504, statusText: 'Offline' });
      }
    })());
    return;
  }

  // C. STRATEGI UNTUK ASET STATIS LAINNYA (Icons, Fonts, Images, Map Tiles, CDN):
  // "Cache First, Fallback to Network"
  event.respondWith((async () => {
    const cachedAsset = await findInCache(req, isSameOrigin ? url : null);

    if (cachedAsset) {
      // Perbarui di latar belakang jika online
      if (navigator.onLine) {
        fetch(req).then((netRes) => {
          if (netRes && netRes.status === 200 && !netRes.redirected) {
            caches.open(DYNAMIC_CACHE).then((cache) => cache.put(req, netRes));
          }
        }).catch(() => {});
      }
      return cachedAsset;
    }

    try {
      const networkRes = await fetch(req);
      if (networkRes && networkRes.status === 200 && !networkRes.redirected) {
        const resClone = networkRes.clone();
        caches.open(DYNAMIC_CACHE).then((cache) => {
          cache.put(req, resClone);
        });
      }
      return networkRes;
    } catch (err) {
      // Fallback jika gagal dimuat saat offline agar tidak memicu error Promise rejection
      if (req.headers.get('accept')?.includes('image/') || url.hostname.includes('tile.openstreetmap.org')) {
        const iconFallback = await caches.match('/assets/icons/icon-192x192.png');
        if (url.hostname.includes('tile.openstreetmap.org')) {
          return new Response('', { status: 204, statusText: 'Offline Tile' });
        }
        if (iconFallback) return iconFallback;
      }
      return new Response('', { status: 504, statusText: 'Offline' });
    }
  })());
});
