<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title inertia>{{ config('app.name') }}</title>
        <script>
            (function () {
                var asked = new URLSearchParams(location.search).get('theme');
                var theme = asked || localStorage.getItem('imladris-theme');
                if (theme === 'dark' || theme === 'light') document.documentElement.dataset.theme = theme;
            })();
        </script>
        @vite('resources/js/app.ts')
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
