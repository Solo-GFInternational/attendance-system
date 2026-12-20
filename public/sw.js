/*
 * Offline support for the site tablets.
 *
 * 1. Emergency Roll Call: the last copy is shown when offline (as before).
 * 2. Offline kiosk mode (tablets an admin approved, see
 *    KioskOfflineController): the kiosk pages, their scripts and the face
 *    models are kept, so people can still sign in when the Wi-Fi drops.
 *    The server marks a page as safe to keep with X-Kiosk-Offline-Cacheable
 *    (never a page showing a one-off "signed in at..." message).
 */

const CACHE_NAME = 'gfi-kiosk-v11';

const EMERGENCY_URL = '/attendance/emergency';

const FACES_URL = '/attendance/offline/faces';

// Kiosk pages kept for offline use. A site link (/attendance/DG) is kept too.
const KIOSK_PAGES = ['/', '/attendance', '/attendance/employee'];
const SITE_LINK = /^\/attendance\/[A-Za-z0-9-]+$/;

// Files that only change with a new version of the app.
const STATIC_PREFIXES = ['/build/', '/models/', '/js/face-api/', '/images/'];


self.addEventListener('install', event => {

    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(cache => cache.add(EMERGENCY_URL))
            .catch(error => console.error('GFI SW cache error:', error))
            .then(() => self.skipWaiting())
    );
});


self.addEventListener('activate', event => {

    event.waitUntil(
        caches.keys()
            .then(names => Promise.all(
                names
                    .filter(name => name !== CACHE_NAME)
                    .map(name => caches.delete(name))
            ))
            .then(() => self.clients.claim())
    );
});


/*
 * The kiosk page sends the files it uses (scripts, styles, face models)
 * so they are there the first time the Wi-Fi drops.
 */
self.addEventListener('message', event => {

    const data = event.data || {};

    if (data.type === 'kiosk-precache' && Array.isArray(data.urls)) {

        event.waitUntil(
            caches.open(CACHE_NAME).then(cache => Promise.all(
                data.urls
                    .filter(url => isStatic(new URL(url, self.location.origin)))
                    .map(url => cache.match(url).then(hit => hit || cache.add(url).catch(() => null)))
            ))
        );
    }

    if (data.type === 'kiosk-forget-faces') {

        event.waitUntil(
            caches.open(CACHE_NAME).then(cache => cache.delete(FACES_URL))
        );
    }
});


function isStatic(url) {
    return url.origin === self.location.origin &&
        STATIC_PREFIXES.some(prefix => url.pathname.startsWith(prefix));
}


self.addEventListener('fetch', event => {

    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (url.pathname === EMERGENCY_URL) {
        event.respondWith(emergencyPage(request));
        return;
    }

    if (url.pathname === FACES_URL) {
        event.respondWith(offlineFaces(request));
        return;
    }

    if (request.mode === 'navigate' &&
        (KIOSK_PAGES.includes(url.pathname) || SITE_LINK.test(url.pathname))) {
        event.respondWith(kioskPage(request, url));
        return;
    }

    if (isStatic(url)) {
        event.respondWith(staticFile(request));
    }
});


/* Newest copy when online; the saved one when not. */
async function kioskPage(request, url) {

    const cache = await caches.open(CACHE_NAME);

    try {

        const response = await fetch(request);

        if (response.ok && response.headers.get('X-Kiosk-Offline-Cacheable') === '1') {
            cache.put(url.pathname, response.clone());
        }

        return response;

    } catch (error) {

        const saved =
            await cache.match(url.pathname) ||
            (SITE_LINK.test(url.pathname) ? await cache.match('/attendance') : null);

        return saved || offlinePage();
    }
}


/* Face data for offline recognition: only for approved tablets. */
async function offlineFaces(request) {

    const cache = await caches.open(CACHE_NAME);

    try {

        const response = await fetch(request);

        if (response.ok) {
            cache.put(FACES_URL, response.clone());
        } else if (response.status === 403) {
            // No longer approved, or moved to another site: remove the copy.
            await cache.delete(FACES_URL);
        }

        return response;

    } catch (error) {

        return await cache.match(FACES_URL) ||
            new Response('{"approved":false}', {
                status: 503,
                headers: { 'Content-Type': 'application/json' },
            });
    }
}


/* Saved copy straight away; refresh it in the background when online. */
async function staticFile(request) {

    const cache = await caches.open(CACHE_NAME);
    const saved = await cache.match(request);

    const fresh = fetch(request)
        .then(response => {
            if (response.ok) {
                cache.put(request, response.clone());
            }
            return response;
        })
        .catch(() => null);

    return saved || await fresh || new Response('', { status: 504 });
}


async function emergencyPage(request) {

    const cache = await caches.open(CACHE_NAME);

    try {

        const response = await fetch(request);

        if (response && response.ok) {
            cache.put(EMERGENCY_URL, response.clone());
        }

        return response;

    } catch (error) {

        return await cache.match(EMERGENCY_URL) || new Response(`
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>Emergency Roll Call</title>
                <style>
                    body { margin: 0; padding: 30px; font-family: Arial, sans-serif; background: #7f1d1d; color: white; text-align: center; }
                    .box { max-width: 600px; margin: 60px auto; padding: 35px; background: white; color: #111827; border-radius: 15px; }
                    h1 { color: #991b1b; }
                </style>
            </head>
            <body>
                <div class="box">
                    <h1>&#x1F6A8; EMERGENCY ROLL CALL</h1>
                    <p>The device is offline.</p>
                    <p>No Emergency Roll Call information has been cached on this device yet.</p>
                    <p>Please connect to the Attendance System once and open this page before using offline mode.</p>
                </div>
            </body>
            </html>
        `, {
            status: 503,
            headers: { 'Content-Type': 'text/html; charset=UTF-8' },
        });
    }
}


function offlinePage() {

    return new Response(`
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Attendance - offline</title>
            <meta http-equiv="refresh" content="20">
            <style>
                body { margin: 0; padding: 30px; font-family: Arial, sans-serif; background: #f1f5f9; color: #111827; text-align: center; }
                .box { max-width: 560px; margin: 60px auto; padding: 35px; background: white; border-radius: 15px; border: 1px solid #e2e8f0; }
            </style>
        </head>
        <body>
            <div class="box">
                <h1>No connection</h1>
                <p>This tablet is offline and has no saved copy of the attendance page yet.</p>
                <p>It will try again automatically. If it keeps happening, ask an administrator to turn on offline mode for this tablet.</p>
            </div>
        </body>
        </html>
    `, {
        status: 503,
        headers: { 'Content-Type': 'text/html; charset=UTF-8' },
    });
}
