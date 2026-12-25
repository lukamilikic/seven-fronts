// Shows push notifications. It caches nothing: the game needs a connection to be of any use.
self.addEventListener('push', (event) => {
    const { title, ...options } = event.data.json();
    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data.url, self.location.origin).href;
    event.waitUntil((async () => {
        // Never navigates an open tab away: it may hold orders that are not saved yet.
        const tabs = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const open = tabs.find((tab) => tab.url === url);
        return open ? open.focus() : self.clients.openWindow(url);
    })());
});
