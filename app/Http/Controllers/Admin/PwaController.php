<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;

/**
 * Serves the admin-only Progressive Web App manifest, scoped service worker, and offline fallback view.
 */
class PwaController extends Controller
{
    public function manifest(): JsonResponse
    {
        $siteName = Schema::hasTable('settings')
            ? Setting::getValue('site_name', 'Pondok Pesantren Kun Karima')
            : 'Pondok Pesantren Kun Karima';

        $shortBrand = str_contains($siteName, 'Kun Karima') ? 'Admin Kun Karima' : 'Admin Panel';

        return response()
            ->json([
                'id' => '/admin',
                'name' => "Panel Pengurus {$siteName}",
                'short_name' => $shortBrand,
                'description' => "Aplikasi manajemen konten dan Asisten AI resmi {$siteName}.",
                'start_url' => '/admin/login',
                'scope' => '/admin',
                'display' => 'standalone',
                'display_override' => ['standalone', 'minimal-ui'],
                'orientation' => 'any',
                'background_color' => '#FAF8F6',
                'theme_color' => '#9B1F23',
                'lang' => 'id',
                'categories' => ['productivity', 'utilities'],
                'icons' => [
                    [
                        'src' => '/pwa/icon-192.png',
                        'sizes' => '192x192',
                        'type' => 'image/png',
                        'purpose' => 'any',
                    ],
                    [
                        'src' => '/pwa/icon-512.png',
                        'sizes' => '512x512',
                        'type' => 'image/png',
                        'purpose' => 'any',
                    ],
                    [
                        'src' => '/pwa/icon-maskable-512.png',
                        'sizes' => '512x512',
                        'type' => 'image/png',
                        'purpose' => 'maskable',
                    ],
                ],
                'shortcuts' => [
                    [
                        'name' => 'Dasbor Admin',
                        'short_name' => 'Dasbor',
                        'url' => '/admin',
                        'icons' => [['src' => '/pwa/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png']],
                    ],
                    [
                        'name' => 'Asisten Konten AI',
                        'short_name' => 'Asisten AI',
                        'url' => '/admin/asisten',
                        'icons' => [['src' => '/pwa/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png']],
                    ],
                    [
                        'name' => 'Berita & Pengumuman',
                        'short_name' => 'Berita',
                        'url' => '/admin/berita',
                        'icons' => [['src' => '/pwa/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png']],
                    ],
                ],
            ], 200, [
                'Content-Type' => 'application/manifest+json; charset=utf-8',
                'Cache-Control' => 'public, max-age=3600',
            ]);
    }

    public function serviceWorker(): Response
    {
        $script = <<<'JS'
const CACHE_NAME = 'kunka-admin-static-v1';
const OFFLINE_URL = '/admin/offline';
const PRECACHE_URLS = [
    OFFLINE_URL,
    '/pwa/icon-192.png',
    '/pwa/icon-512.png',
    '/images/logo-kun-karima.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE_URLS))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // Never cache authenticated Inertia JSON payloads or CSRF-sensitive endpoints.
    if (request.headers.has('X-Inertia')) {
        return;
    }

    // Admin page navigations always hit the network first; serve branded offline screen only when disconnected.
    if (request.mode === 'navigate' && url.pathname.startsWith('/admin')) {
        event.respondWith(
            fetch(request).catch(async () => {
                const cached = await caches.match(OFFLINE_URL);
                return cached || new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain' } });
            }),
        );
        return;
    }

    // Cache immutable static build bundles and PWA icons for fast repeat loads.
    const isStaticAsset =
        url.pathname.startsWith('/build/assets/') ||
        url.pathname.startsWith('/pwa/') ||
        url.pathname === '/images/logo-kun-karima.png';

    if (isStaticAsset) {
        event.respondWith(
            caches.match(request).then(
                (cached) =>
                    cached ||
                    fetch(request).then((response) => {
                        if (response.ok) {
                            const clone = response.clone();
                            caches.open(CACHE_NAME).then((cache) => cache.put(request, clone));
                        }
                        return response;
                    }),
            ),
        );
    }
});
JS;

        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Service-Worker-Allowed' => '/admin',
        ]);
    }

    public function offline(): Response
    {
        return response()
            ->view('admin.offline')
            ->header('Cache-Control', 'no-cache, must-revalidate');
    }
}
