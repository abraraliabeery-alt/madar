self.addEventListener('push', event => {
    event.waitUntil(self.registration.showNotification('مدار التفاوض', {
        body: 'لديك تنبيهات عمل جديدة. افتح لوحة التحكم للاطلاع عليها.',
        tag: 'employee-inbox',
        renotify: true
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    event.waitUntil(clients.openWindow(new URL('facility/notifications', self.registration.scope).href));
});
