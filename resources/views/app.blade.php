<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        @if (request()->is('admin', 'admin/*'))
            <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
        @else
            <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        @endif
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @php
            $seoData = $seo ?? [];
            $seoTitle = $seoData['title'] ?? config('app.name', 'Pondok Pesantren Kun Karima');
            $seoDescription = $seoData['description'] ?? 'Website resmi Pondok Pesantren Kun Karima: informasi profil, program pendidikan, pendaftaran santri baru (PSB), donasi, dan berita.';
            $seoImage = $seoData['image'] ?? url('/images/logo-kun-karima.png');
            $seoUrl = $seoData['url'] ?? url()->current();
            $seoType = $seoData['type'] ?? 'website';
        @endphp

        <title inertia>{{ $seoTitle }}</title>
        <meta name="description" content="{{ $seoDescription }}">
        <meta property="og:site_name" content="{{ config('app.name', 'Kun Karima') }}">
        <meta property="og:type" content="{{ $seoType }}">
        <meta property="og:title" content="{{ $seoTitle }}">
        <meta property="og:description" content="{{ $seoDescription }}">
        <meta property="og:image" content="{{ $seoImage }}">
        <meta property="og:url" content="{{ $seoUrl }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $seoTitle }}">
        <meta name="twitter:description" content="{{ $seoDescription }}">
        <meta name="twitter:image" content="{{ $seoImage }}">

        <link rel="icon" type="image/png" href="/images/logo-kun-karima.png">
        @if (request()->is('admin', 'admin/*'))
            <link rel="manifest" href="/admin/manifest.webmanifest">
            <link rel="apple-touch-icon" sizes="180x180" href="/pwa/apple-touch-icon.png">
            <meta name="theme-color" content="#9B1F23">
            <meta name="mobile-web-app-capable" content="yes">
            <meta name="apple-mobile-web-app-capable" content="yes">
            <meta name="apple-mobile-web-app-status-bar-style" content="default">
            <meta name="apple-mobile-web-app-title" content="Admin Kun Karima">
        @endif
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800|newsreader:400,500,600,400i|amiri:400,700&display=swap" rel="stylesheet" />

        @unless (request()->is('admin', 'admin/*', 'login', 'forgot-password', 'reset-password*', 'settings*'))
            @php
                $publicSettings = \App\Models\Setting::allKeyed();
                $umamiId = $publicSettings['umami_website_id'] ?? null;
                $umamiUrl = $publicSettings['umami_script_url'] ?? null;
                $ga4Id = $publicSettings['ga4_measurement_id'] ?? null;
            @endphp
            @if ($umamiId && $umamiUrl)
                <script defer src="{{ $umamiUrl }}" data-website-id="{{ $umamiId }}"></script>
            @endif
            @if ($ga4Id && preg_match('/^G-[A-Z0-9]+$/i', $ga4Id))
                <script async src="https://www.googletagmanager.com/gtag/js?id={{ $ga4Id }}"></script>
                <script>
                    window.dataLayer = window.dataLayer || [];
                    function gtag(){dataLayer.push(arguments);}
                    gtag('js', new Date());
                    gtag('config', '{{ $ga4Id }}');
                </script>
            @endif
        @endunless

        @routes
        @vite(['resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
