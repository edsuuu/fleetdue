{{-- O WebKit ignora scroll-padding e, um instante depois do foco, deixa o item embaixo da parte presa. uncover() o traz de volta. --}}
<div
    x-data="{
        uncover(item) {
            if (! item.matches(':focus-visible')) {
                return;
            }

            setTimeout(() => {
                const hidden = $refs.top.getBoundingClientRect().bottom - item.getBoundingClientRect().top;

                if (hidden > 0) {
                    window.scrollBy(0, -hidden - 8);
                }
            }, 50);
        },
    }"
>
    {{-- A altura medida diz quanto da linha do tempo fica presa e onde o foco do teclado para, sem ficar embaixo dela. --}}
    <div class="panel-top" x-ref="top" x-init="new ResizeObserver(() => document.documentElement.style.setProperty('--panel-height', $el.offsetHeight + 'px')).observe($el)">
        <header class="panel-head">
            <h1 class="subtitle">{{ $date }}</h1>

            @if (! is_null($vehicle) || ! is_null($chosen))
                <a href="{{ route('today') }}" wire:navigate class="link">Ver a frota inteira</a>
            @endif

            <a href="{{ route('availability') }}" wire:navigate class="link">Buscar carro livre</a>
        </header>

        <livewire:availability.timeline :per-page="8" :vehicle-ids="$vehicleIds" :table="is_null($vehicle) ? 'folded' : 'none'" />
    </div>

    <div class="panel-bottom" x-on:focusin="uncover($event.target)">
        @if (! is_null($vehicle))
            <section aria-labelledby="titulo-carro">
                <header class="panel-car">
                    <x-plate :value="$vehicle->plate" />
                    <h2 id="titulo-carro" class="subtitle"><x-vehicle-name :value="$vehicle->brand.' '.$vehicle->model" /></h2>
                </header>

                <livewire:availability.timeline :vehicle-ids="$vehicleIds" table="only" />
            </section>
        @else
            <div class="agenda">
                @foreach ($lists as $key => $list)
                    <section id="lista-{{ $key }}" class="agenda-list" aria-labelledby="titulo-{{ $key }}" wire:key="lista-{{ $key }}">
                        <h2 id="titulo-{{ $key }}">{{ $list['title'] }} <span class="soft mono">{{ count($list['rows']) }}</span></h2>

                        @if ($list['rows'] === [])
                            <p class="soft">{{ $list['empty'] }}</p>
                        @else
                            <ul>
                                @foreach ($list['rows'] as $row)
                                    <li wire:key="{{ $key }}-{{ $row['id'] }}">
                                        <a href="{{ $row['url'] }}" wire:navigate class="agenda-row">
                                            <x-plate :value="$row['plate']" />
                                            <span class="agenda-text">
                                                <strong><x-vehicle-name :value="$row['title']" /></strong>
                                                <span class="soft">{{ $row['detail'] }}</span>
                                                @if (! is_null($row['note']))
                                                    <span class="agenda-note">{{ $row['note'] }}</span>
                                                @endif
                                            </span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endforeach
            </div>
        @endif

        <nav class="panel-more" aria-label="Telas completas">
            <a href="{{ route('rentals.index') }}" wire:navigate class="link">Todas as locações</a>
            <a href="{{ route('maintenances.index') }}" wire:navigate class="link">Todas as manutenções</a>
            <a href="{{ route('fines.index') }}" wire:navigate class="link">Todas as multas</a>
            <a href="{{ route('fleet.index') }}" wire:navigate class="link">Frota</a>
        </nav>
    </div>
</div>
