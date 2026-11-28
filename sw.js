// SIKAWAS Service Worker - Progressive Web App & Offline-First Engine
// Version: sikawas-pwa-v1.0.0

const CACHE_NAME = 'sikawas-cache-v1.0.0';
const DYNAMIC_CACHE = 'sikawas-dynamic-v1.0.0';

// Aset inti yang wajib di-cache saat instalasi PWA
const PRECACHE_ASSETS = [
  '/',
  '/index.php',
  '/pages/masyarakat/buat_laporan.php',
  '/pages/masyarakat/riwayat_laporan.php',
  '/offline.html',
  '/manifest.json',
  '/assets/css/style.css',
  '/assets/css/auth.css',
  '/assets/icons/icon-72x72.png',
  '/assets/icons/icon-96x96.png',
  '/assets/icons/icon-128x128.png',
  '/assets/icons/icon-144x144.png',
  '/assets/icons/icon-152x152.png',
  '/assets/icons/icon-192x192.png',
  '/assets/icons/icon-384x384.png',
  '/assets/icons/icon-512x512.png',
  '/favicon.ico',
  'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css',
  'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
  'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js'
];

// 1. INSTALL EVENT: Pre-cache aset statis
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      console.log('[SIKAWAS SW] Pre-caching static assets...');
      // Gunakan addAll dengan tangkapan error per item agar jika satu CDN lambat/gagal, cache tetap jalan
      return Promise.allSettled(
        PRECACHE_ASSETS.map((url) => {
          return cache.add(url).catch((err) => {
            console.warn('[SIKAWAS SW] Gagal pre-cache:', url, err);
          });
        })
      );
    }).then(() => self.skipWaiting())
  );
});

// 2. ACTIVATE EVENT: Bersihkan cache versi lama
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

// 3. FETCH EVENT: Strategi Caching Pintar
self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);

  // Abaikan non-GET request (seperti form POST atau sync API)
  if (req.method !== 'GET') {
    return;
  }

  // Abaikan panggilan API sinkronisasi
  if (url.pathname.includes('/api/')) {
    return;
  }

  // A. STRATEGI UNTUK HALAMAN HTML / NAVIGASI:
  // "Network First, Fallback to Cache, Fallback to Offline Page"
  if (req.mode === 'navigate' || req.headers.get('accept')?.includes('text/html')) {
    event.respondWith(
      fetch(req)
        .then((networkRes) => {
          // Jika sukses ambil dari internet, perbarui cache untuk salinan offline berikutnya
          if (networkRes && networkRes.status === 200) {
            const resClone = networkRes.clone();
            caches.open(DYNAMIC_CACHE).then((cache) => {
              cache.put(req, resClone);
            });
          }
          return networkRes;
        })
        .catch(async () => {
          // Jika gagal (tidak ada sinyal), ambil dari cache
          const cachedRes = await caches.match(req);
          if (cachedRes) {
            return cachedRes;
          }
          // Jika URL spesifik belum pernah dicache, arahkan ke offline.html
          const offlinePage = await caches.match('/offline.html');
          if (offlinePage) {
            return offlinePage;
          }
          return new Response(
            '<h1>SIKAWAS Offline</h1><p>Anda sedang tidak terhubung ke jaringan internet.</p>',
            { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
          );
        })
    );
    return;
  }

  // B. STRATEGI UNTUK ASET STATIS (CSS, JS, Fonts, Images):
  // "Cache First, Fallback to Network"
  event.respondWith(
    caches.match(req).then((cachedRes) => {
      if (cachedRes) {
        // Ambil versi update di latar belakang (stale-while-revalidate)
        fetch(req).then((netRes) => {
          if (netRes && netRes.status === 200) {
            caches.open(DYNAMIC_CACHE).then((cache) => cache.put(req, netRes));
          }
        }).catch(() => {});
        return cachedRes;
      }

      // Jika belum ada di cache, ambil dari jaringan lalu simpan
      return fetch(req)
        .then((networkRes) => {
          if (networkRes && networkRes.status === 200) {
            const resClone = networkRes.clone();
            caches.open(DYNAMIC_CACHE).then((cache) => {
              cache.put(req, resClone);
            });
          }
          return networkRes;
        })
        .catch(() => {
          // Jika file gambar gagal dimuat saat offline
          if (req.headers.get('accept')?.includes('image/')) {
            return caches.match('/assets/icons/icon-192x192.png');
          }
        });
    })
  );
});
