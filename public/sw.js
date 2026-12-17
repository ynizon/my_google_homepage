/*
 * Service worker : garde une copie de la page d'accueil (menu, evenements, photo)
 * pour l'afficher meme quand le serveur est injoignable.
 *
 * - Pages (navigation) et photos : reseau d'abord, copie en cache en secours.
 * - CSS, JS, polices : cache d'abord, mis a jour en arriere-plan.
 * - Le reste (POST, /refreshEmails, /refresh...) passe directement au reseau.
 */
const CACHE = 'homepage-v1';
const NETWORK_TIMEOUT_MS = 5000;
const FALLBACK_PAGE = '/main';
const MAX_PICTURES = 15;
const PRECACHE = [
    '/css/material.blue-light_blue.min.css',
    '/css/style.css',
    '/css/fontawesome.min.css',
    '/css/brands.min.css',
    '/css/regular.min.css',
    '/css/solid.min.css',
    '/webfonts/fa-brands-400.woff2',
    '/webfonts/fa-regular-400.woff2',
    '/webfonts/fa-solid-900.woff2',
    '/screenshot.jpg',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

// Message envoye par la page a la deconnexion
self.addEventListener('message', (event) => {
    if (event.data === 'clear-cache') {
        event.waitUntil(caches.delete(CACHE));
    }
});

function fetchWithTimeout(request) {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('timeout')), NETWORK_TIMEOUT_MS);
        fetch(request).then(
            (response) => { clearTimeout(timer); resolve(response); },
            (error) => { clearTimeout(timer); reject(error); }
        );
    });
}

// Une reponse issue d'une redirection ne peut pas etre resservie telle quelle pour une navigation
async function cleanResponse(response) {
    if (!response.redirected) {
        return response;
    }
    const body = await response.blob();
    return new Response(body, { status: response.status, statusText: response.statusText, headers: response.headers });
}

// Ne garde que les dernieres photos vues
async function trimPictures(cache) {
    const pictures = (await cache.keys()).filter((r) => new URL(r.url).pathname === '/picture');
    for (const old of pictures.slice(0, Math.max(0, pictures.length - MAX_PICTURES))) {
        await cache.delete(old);
    }
}

async function networkFirst(request, isPage) {
    const cache = await caches.open(CACHE);
    try {
        const response = await fetchWithTimeout(request);
        // Une erreur serveur (500, 503...) est traitee comme une indisponibilite
        if (response.status >= 500) {
            throw new Error('server error ' + response.status);
        }
        if (response.ok) {
            const copy = await cleanResponse(response.clone());
            await cache.put(request, copy.clone());
            // La page d'accueil est aussi gardee sous son adresse finale (/ redirige vers /main)
            if (isPage && response.redirected) {
                await cache.put(new URL(response.url).pathname, copy);
            }
        }
        if (!isPage) {
            await trimPictures(cache);
        }
        return isPage ? cleanResponse(response) : response;
    } catch (error) {
        // Page : la meme adresse, sinon la page d'accueil. Photo : la meme, sinon une autre deja vue.
        const cached = await cache.match(request)
            || await cache.match(isPage ? FALLBACK_PAGE : request, { ignoreSearch: !isPage });
        if (cached) {
            return cached;
        }
        if (isPage) {
            return new Response(
                '<!doctype html><meta charset="utf-8"><title>Hors ligne</title>' +
                '<p style="font-family:sans-serif;text-align:center;margin-top:20%">' +
                'Le site est indisponible et aucune copie n\'est encore enregistrée.</p>',
                { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
            );
        }
        throw error;
    }
}

async function staleWhileRevalidate(request) {
    const cache = await caches.open(CACHE);
    const cached = await cache.match(request);
    const network = fetch(request)
        .then((response) => {
            if (response.ok || response.type === 'opaque') {
                cache.put(request, response.clone());
            }
            return response;
        })
        .catch(() => cached);
    return cached || network;
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }
    const url = new URL(request.url);
    const sameOrigin = url.origin === self.location.origin;

    // Pages de l'application
    if (request.mode === 'navigate' && sameOrigin) {
        event.respondWith(networkFirst(request, true));
        return;
    }

    // Photo affichee : on garde la derniere copie
    if (sameOrigin && url.pathname === '/picture') {
        event.respondWith(networkFirst(request, false));
        return;
    }

    // CSS, JS, polices, images statiques (y compris polices externes)
    if (['style', 'script', 'font', 'image'].includes(request.destination)) {
        event.respondWith(staleWhileRevalidate(request));
    }
});
