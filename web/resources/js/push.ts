/** False on iPhones and iPads until the site is on the Home Screen, and in browsers without push. */
export const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

/** This device's subscription, if it has one. */
export async function current(): Promise<PushSubscription | null> {
    const registration = supported ? await navigator.serviceWorker.getRegistration() : undefined;
    return (await registration?.pushManager.getSubscription()) ?? null;
}

/** Asks for permission. Returns null if the person said no. */
export async function subscribe(key: string): Promise<PushSubscription | null> {
    if ((await Notification.requestPermission()) !== 'granted') return null;
    await navigator.serviceWorker.register('/sw.js');
    const { pushManager } = await navigator.serviceWorker.ready;
    await (await pushManager.getSubscription())?.unsubscribe(); // it may belong to an older key
    return pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
}
