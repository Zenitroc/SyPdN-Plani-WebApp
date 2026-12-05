// Service worker mínimo: existe para que el navegador permita instalar PolliWeb como app.
// No guarda nada en caché (todo va a la red), así nunca se sirven archivos viejos.
// Al activarse borra las cachés que hubiera dejado una versión anterior.

self.addEventListener('install', () => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(keys.map(key => caches.delete(key)));
    await self.clients.claim();
  })());
});
