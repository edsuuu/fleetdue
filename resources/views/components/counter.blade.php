<header @class(['counter', 'is-inside' => $inside])>
    <x-app-logo :href="route('home')" wire:navigate />

    @auth
        <nav class="counter-board" aria-label="Balcão">
            <a href="{{ route('today') }}" wire:navigate @class(['counter-item', 'counter-home', 'is-attention' => $alerts > 0])>
                <span>Balcão</span>
                @if ($alerts > 0)
                    <span><strong class="counter-number">{{ $alerts }}</strong> em alerta</span>
                @endif
            </a>

            <ul class="counter-items">
                @foreach ($counters as $counter)
                    <li>
                        <a href="{{ $counter['url'] }}" wire:navigate @class(['counter-item', 'is-attention' => $counter['attention'], 'is-zero' => $counter['count'] === 0]) @if ($counter['current']) aria-current="page" @endif>
                            <strong class="counter-number">{{ $counter['count'] }}</strong>
                            <span>{{ $counter['label'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="counter-actions">
            <a href="{{ route('rentals.create') }}" wire:navigate class="btn counter-new" @if (request()->routeIs('rentals.create')) aria-current="page" @endif>Nova reserva</a>

            <div x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false; $refs.trigger.focus()" class="menu">
                <button type="button" x-ref="trigger" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-controls="menu-cadastros" class="btn menu-trigger">
                    Cadastros
                    <x-icon name="chevrons-up-down" class="size-4" />
                </button>

                <div id="menu-cadastros" x-show="open" x-cloak class="menu-panel">
                    <nav aria-label="Cadastros">
                        @foreach ($records as $record)
                            <a href="{{ $record['url'] }}" wire:navigate class="menu-item" @if ($record['current']) aria-current="page" @endif>{{ $record['label'] }}</a>
                        @endforeach
                    </nav>

                    <div class="menu-who">
                        <strong>{{ auth()->user()->name }}</strong>
                        <span class="soft">{{ auth()->user()->email }}</span>
                    </div>

                    <a href="{{ route('profile.edit') }}" wire:navigate class="menu-item">
                        <x-icon name="cog" class="size-4" />
                        Configurações
                    </a>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf

                        <button type="submit" data-test="logout-button" class="menu-item">
                            <x-icon name="arrow-right-start-on-rectangle" class="size-4" />
                            Sair
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endauth
</header>
