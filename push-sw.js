'use strict';
self.addEventListener('push', event => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (_) {}
    const id = /^\d+$/.test(String(data.id)) ? String(data.id) : '';
    event.waitUntil(self.registration.showNotification(
        typeof data.title === 'string' ? data.title : 'Пивляндия',
        { body: typeof data.body === 'string' ? data.body : 'У вас новое сообщение.',
          icon: new URL('push-icon-192.png?v=brand-1', self.registration.scope).href,
          tag: id ? 'pivland-' + id : 'pivland-message',
          data: { id } }
    ));
});
self.addEventListener('notificationclick', event => {
    event.notification.close();
    const id = String(event.notification.data?.id || '');
    const url = new URL('index.php', self.registration.scope);
    if (/^\d+$/.test(id)) url.searchParams.set('push_open', id);
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({type:'window',includeUncontrolled:true});
        const client = windows.find(c => c.url.startsWith(self.registration.scope));
        if (client) { await client.navigate(url.href); return client.focus(); }
        return self.clients.openWindow(url.href);
    })());
});
