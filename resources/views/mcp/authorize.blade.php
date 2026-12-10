<!DOCTYPE html>
<html lang="id" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <script>
        (function() {
            const appearance = '{{ $appearance ?? "system" }}';

            if (appearance === 'system') {
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (prefersDark) {
                    document.documentElement.classList.add('dark');
                }
            }
        })();
    </script>

    <title>Izinkan Akses MCP - {{ config('app.name', 'Pondok Pesantren Kun Karima') }}</title>
    <link rel="icon" type="image/png" href="/images/logo-kun-karima.png" />

    @php
        // Halaman consent OAuth wajib selalu bisa dirender. Jangan sampai 500 hanya
        // karena aset Vite belum dibangun, sebab kegagalan di sini memutus alur login MCP.
        $viteManifestPath = public_path('build/manifest.json');
        $viteManifest = file_exists($viteManifestPath)
            ? (json_decode((string) file_get_contents($viteManifestPath), true) ?: [])
            : [];
        $hasHotFile = file_exists(public_path('hot'));
        $hasCssEntry = isset($viteManifest['resources/css/app.css']['file']);
        $appCssFiles = (array) ($viteManifest['resources/js/app.ts']['css'] ?? []);
    @endphp

    @if ($hasHotFile || $hasCssEntry)
        @vite(['resources/css/app.css'])
    @elseif ($appCssFiles !== [])
        @foreach ($appCssFiles as $appCssFile)
            <link rel="stylesheet" href="{{ asset('build/'.$appCssFile) }}">
        @endforeach
    @endif
</head>
<body class="font-sans antialiased bg-background text-foreground">
@php
    $canUseMcp = $user && ($user->is_active ?? false) && $user->hasAnyRole(['superadmin', 'editor']);
    $redirectUri = request()->query('redirect_uri', $client->redirect_uris[0] ?? null);
@endphp
<div class="min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-md">
        <div class="rounded-2xl border bg-card text-card-foreground shadow-sm">
            <div class="flex flex-col space-y-2 p-6 text-center">
                <div class="flex items-center justify-center mb-2">
                    <img src="/images/logo-kun-karima.png" alt="Logo Kun Karima" class="h-12 w-12 rounded-lg object-contain">
                </div>

                <h1 class="text-xl font-bold tracking-tight">
                    Izinkan {{ $client->name }}?
                </h1>

                <p class="text-sm text-muted-foreground">
                    Aplikasi AI eksternal meminta izin terhubung ke MCP server konten website
                    <strong>Pondok Pesantren Kun Karima</strong>.
                </p>

                @if ($redirectUri)
                <p class="text-xs text-muted-foreground break-all">
                    Setelah menyetujui, Anda akan diarahkan kembali ke: {{ $redirectUri }}
                </p>
                @endif
            </div>

            <div class="p-6 pt-0 space-y-4">
                <div class="rounded-xl border p-3.5 bg-muted/40 text-sm">
                    <p class="text-xs text-muted-foreground mb-1">Masuk sebagai akun pengurus:</p>
                    <p class="font-semibold">{{ $user->name }} ({{ $user->email }})</p>
                </div>

                @if (! $canUseMcp)
                    <div class="rounded-xl border border-destructive/40 bg-destructive/10 p-3.5 text-xs text-destructive">
                        Akun ini sedang nonaktif atau tidak memiliki peran Superadmin/Editor untuk menggunakan MCP Admin.
                    </div>
                @endif

                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Batasan & Hak Akses:</p>
                    <ul class="space-y-2 text-xs text-muted-foreground">
                        @if (count($scopes) > 0)
                            @foreach ($scopes as $scope)
                                <li class="flex items-start gap-2">
                                    <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-primary"></span>
                                    <span>{{ $scope->description }}</span>
                                </li>
                            @endforeach
                        @else
                            <li class="flex items-start gap-2">
                                <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-primary"></span>
                                <span>Membaca dan menyiapkan usulan perubahan konten sesuai RBAC akun Anda.</span>
                            </li>
                        @endif
                        <li class="flex items-start gap-2">
                            <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-600"></span>
                            <span>Berita baru selalu disimpan sebagai Draf, dan perubahan baru tersimpan setelah langkah konfirmasi.</span>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="flex items-center p-6 pt-0 gap-3">
                <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="state" value="{{ $request->state }}">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" class="inline-flex items-center justify-center rounded-lg border border-input bg-background hover:bg-accent hover:text-accent-foreground h-10 px-4 text-sm font-medium w-full">
                        Tolak
                    </button>
                </form>

                @if ($canUseMcp)
                    <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1" id="authorizeForm">
                        @csrf
                        <input type="hidden" name="state" value="{{ $request->state }}">
                        <input type="hidden" name="client_id" value="{{ $client->id }}">
                        <input type="hidden" name="auth_token" value="{{ $authToken }}">
                        <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-primary text-primary-foreground hover:bg-primary/90 h-10 px-4 text-sm font-semibold w-full" id="authorizeButton">
                            <span id="authorizeText">Izinkan Akses</span>
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('authorizeForm');
        const button = document.getElementById('authorizeButton');
        const authorizeText = document.getElementById('authorizeText');
        if (!form || !button || !authorizeText) return;

        form.addEventListener('submit', function() {
            button.disabled = true;
            authorizeText.textContent = 'Mengizinkan...';
        });
    });
</script>
</body>
</html>
