<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="color-scheme" content="light dark" />

        <title>
            {{ filled($title ?? null) ? $title.' - '.config('app.name', 'fleetdue') : config('app.name', 'fleetdue') }}
        </title>

        <link rel="icon" href="/favicon.ico" sizes="32x32">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        <script>
            (() => {
                const appearance = localStorage.getItem('appearance');

                if (appearance === 'light' || appearance === 'dark') {
                    document.documentElement.dataset.theme = appearance;
                }
            })();
        </script>

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
    </head>
    <body>
        <a class="skip" href="#conteudo">Pular para o conteúdo</a>

        @if ($layout === 'counter')
            <x-counter />

            <main id="conteudo" tabindex="-1" class="main">
                {{ $slot }}
            </main>
        @else
            <main id="conteudo" tabindex="-1" class="auth">
                {{ $slot }}
            </main>
        @endif

        <x-toast />

        @livewireScripts
    </body>
</html>
