<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#9B1F23">
    <title>Offline - Panel Pengurus Kun Karima</title>
    <style>
        :root {
            color-scheme: light dark;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: #faf8f6;
            color: #1f1b1a;
        }
        @media (prefers-color-scheme: dark) {
            body {
                background: #141110;
                color: #f4efec;
            }
            .card {
                background: #1f1a19 !important;
                border-color: #342b29 !important;
            }
            .muted {
                color: #bfb5b1 !important;
            }
        }
        .card {
            width: 100%;
            max-width: 400px;
            background: #ffffff;
            border: 1px solid #e7dfda;
            border-radius: 20px;
            padding: 28px 24px;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.06);
        }
        .logo {
            width: 68px;
            height: 68px;
            object-fit: contain;
            margin: 0 auto 14px;
            display: block;
        }
        h1 {
            margin: 0 0 8px;
            font-size: 1.125rem;
            font-weight: 700;
        }
        .muted {
            margin: 0 0 20px;
            font-size: 0.875rem;
            line-height: 1.5;
            color: #6b5f5a;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            border: 0;
            border-radius: 12px;
            padding: 11px 16px;
            font-size: 0.875rem;
            font-weight: 600;
            color: #ffffff;
            background: #9B1F23;
            cursor: pointer;
            text-decoration: none;
        }
        .btn:active {
            opacity: 0.9;
        }
    </style>
</head>
<body>
    <main class="card">
        <img src="/images/logo-kun-karima.png" alt="Logo Kun Karima" class="logo">
        <h1>Koneksi Internet Terputus</h1>
        <p class="muted">
            Panel Pengurus Kun Karima membutuhkan koneksi internet untuk memuat data dan menyimpan perubahan dengan aman.
        </p>
        <button type="button" class="btn" onclick="window.location.href='/admin'">
            Coba Muat Ulang
        </button>
    </main>
</body>
</html>
