<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="color-scheme" content="light dark" />

        <title>
            {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Locadora') : config('app.name', 'Locadora') }}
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

        @if ($layout === 'sidebar')
            <div class="app" x-data="{ sidebarOpen: false }" x-on:keydown.escape.window="sidebarOpen = false">
                <x-sidebar />

                <div class="app-column">
                    <header class="topbar">
                        <button
                            type="button"
                            x-on:click="sidebarOpen = true"
                            x-bind:aria-expanded="sidebarOpen.toString()"
                            aria-controls="menu-lateral"
                            aria-label="Abrir menu"
                            class="btn btn-ghost btn-icon"
                        >
                            <x-icon name="bars-2" />
                        </button>

                        <x-app-logo :href="route('home')" wire:navigate />
                    </header>

                    <main id="conteudo" tabindex="-1" class="main">
                        {{ $slot }}
                    </main>
                </div>
            </div>
        @else
            <main id="conteudo" tabindex="-1" class="auth">
                {{ $slot }}
            </main>
        @endif

        <x-toast />

        @livewireScripts
    </body>
</html>
