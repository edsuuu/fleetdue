<section>
    <x-page-header title="Hoje" :subtitle="$date">
        <x-slot:actions>
            <x-forms.button :href="route('availability')" variant="outline">Ver disponibilidade</x-forms.button>
            <x-forms.button :href="route('rentals.create')">Nova reserva</x-forms.button>
        </x-slot:actions>
    </x-page-header>

    <nav class="board" aria-label="Resumo do dia">
        @foreach ($lists as $key => $list)
            <a href="#lista-{{ $key }}" @class(['board-item', 'is-attention' => $list['attention'] && count($list['rows']) > 0])>
                <strong class="board-count">{{ count($list['rows']) }}</strong>
                <span>{{ $list['title'] }}</span>
            </a>
        @endforeach
    </nav>

    <livewire:availability.timeline :per-page="8" />

    <div class="agenda">
        @foreach ($lists as $key => $list)
            <section id="lista-{{ $key }}" class="agenda-list" aria-labelledby="titulo-{{ $key }}" tabindex="-1">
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
</section>
