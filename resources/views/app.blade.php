<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="app-env" content="{{ config('app.env') }}">
    <meta name="theme-color" content="#0d9488">
    <link rel="icon" type="image/png" href="/images/logo-padang.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <title>Dashboard Eksekutif — Sistem Verifikasi & Monitoring Kota Padang</title>
    <script>
        (function () {
            try {
                var mode = localStorage.getItem('ewalikota_theme') || 'light';
                var isDark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                if (isDark) document.documentElement.classList.add('dark');
            } catch (e) {}
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body class="bg-background text-foreground antialiased selection:bg-primary/15">
    <div id="app"></div>
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js').catch(function () {});
            });
        }
    </script>
</body>
</html>
