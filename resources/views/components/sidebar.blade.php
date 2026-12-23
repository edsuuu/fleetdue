<div x-show="sidebarOpen" x-cloak x-on:click="sidebarOpen = false" class="scrim"></div>

<aside id="menu-lateral" class="sidebar" x-bind:class="{ 'is-open': sidebarOpen }" x-trap.noscroll="sidebarOpen">
    <div class="sidebar-head">
        <x-app-logo :href="route('home')" wire:navigate />

        <button type="button" x-on:click="sidebarOpen = false" aria-label="Fechar menu" class="btn btn-ghost btn-icon sidebar-close">
            <x-icon name="x-mark" />
        </button>
    </div>

    @auth
        <nav aria-label="Menu principal">
            @foreach ($areas as $area => $items)
                <div>
                    <p class="nav-title">{{ $area }}</p>

                    <ul class="nav-group">
                        @foreach ($items as $item)
                            <li>
                                <a href="{{ $item['url'] }}" class="nav-item" wire:navigate @if ($item['current']) aria-current="page" @endif>
                                    {{ $item['label'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </nav>

        <x-user-menu />
    @endauth
</aside>
