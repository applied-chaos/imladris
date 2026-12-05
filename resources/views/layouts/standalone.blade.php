<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
    <head>
        @include('partials.head')
        <title>@yield('title') - Imladris</title>
        @vite('resources/css/standalone.css')
    </head>
    <body>
        <div class="app app--global">
            <a class="skip-link" href="#main">Skip to main content</a>
            <header class="topbar">
                <a class="brand" href="/"><span class="brand-mark"><svg aria-hidden="true"><use href="/icons.svg#brand" /></svg></span>Imladris</a>
                <button class="top-btn ml-auto" type="button" aria-label="Switch theme" id="theme-toggle">
                    <x-icon class="theme-light-only" name="moon" /><x-icon class="theme-dark-only" name="sun" />
                </button>
            </header>
            <main id="main" class="standalone-main" tabindex="-1">
                <div class="standalone-card">
                    @yield('content')
                </div>
            </main>
        </div>
        <script>
            document.getElementById('theme-toggle').addEventListener('click', function () {
                var next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
                document.documentElement.dataset.theme = next;
                localStorage.setItem('imladris-theme', next);
            });
        </script>
    </body>
</html>
