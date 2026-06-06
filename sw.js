const CACHE_NAME = 'berkah-laundry-v1';
const ASSETS_TO_CACHE = [
  './',
  './index.php',
  './assets/css/style.css',
  './assets/js/app.js',
  './assets/logo.png',
  './manifest.json'
];

// Install Event: Menyimpan aset ke cache
self.addEventListener('install', e => {
  e.waitUntil(
    caches.open(CACHE_NAME).then(cache => {
      return cache.addAll(ASSETS_TO_CACHE);
    })
  );
});

// Fetch Event: Mengambil dari cache jika ada, jika tidak ambil dari network
self.addEventListener('fetch', e => {
  e.respondWith(
    caches.match(e.request).then(response => {
      return response || fetch(e.request);
    })
  );
});

// Activate Event: Menghapus cache lama saat ada versi baru
self.addEventListener('activate', e => {
  e.waitUntil(
    caches.keys().then(keys => {
      return Promise.all(
        keys.filter(key => key !== CACHE_NAME).map(key => caches.delete(key))
      );
    })
  );
});