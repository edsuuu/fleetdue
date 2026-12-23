<div x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false; $refs.trigger.focus()" class="menu">
    <button type="button" x-ref="trigger" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" data-test="sidebar-menu-button" class="menu-trigger">
        <span class="avatar" aria-hidden="true">{{ auth()->user()->initials() }}</span>
        <span class="truncate-text">{{ auth()->user()->name }}</span>
        <x-icon name="chevrons-up-down" class="size-4" />
    </button>

    <div x-show="open" x-cloak class="menu-panel">
        <div class="menu-who">
            <strong class="truncate-text">{{ auth()->user()->name }}</strong>
            <span class="soft truncate-text">{{ auth()->user()->email }}</span>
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
