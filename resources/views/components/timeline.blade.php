@props(['days', 'rows', 'hours', 'now'])

{{-- Grade de uma coluna por hora. A barra diz onde começa e termina; o navegador põe em outra faixa a que se cruza. --}}
<div {{ $attributes->class('timeline') }} style="--hours: {{ $hours }}; --days: {{ count($days) }}">
    <ul class="timeline-legend" aria-label="Legenda">
        <li><span class="status status-reserved">R · Reservada</span></li>
        <li><span class="status status-open">N · Na rua</span></li>
        <li><span class="status status-late">A · Atrasada</span></li>
        <li><span class="status status-maintenance timeline-hatch">M · Manutenção</span></li>
        <li><span class="status status-late">O · Oficina atrasada</span></li>
        <li><span class="status status-closed">E · Encerrada</span></li>
        <li class="soft"><span class="timeline-now-key" aria-hidden="true"></span>agora</li>
    </ul>

    <div class="timeline-row timeline-head" aria-hidden="true">
        <span class="timeline-label soft">Veículo</span>
        <div class="timeline-track">
            @foreach ($days as $day)
                <span @class(['timeline-day', 'is-today' => $day['today'], 'is-weekend' => $day['weekend']])>
                    <span class="timeline-weekday">{{ $day['weekday'] }}</span>
                    <span>{{ $day['number'] }}</span>
                </span>
            @endforeach
        </div>
    </div>

    <ul class="timeline-rows">
        @foreach ($rows as $row)
            <li class="timeline-row" wire:key="timeline-{{ $row['vehicle_id'] }}">
                <span class="timeline-label">
                    <x-plate :value="$row['plate']" />
                    <span class="timeline-name"><x-vehicle-name :value="$row['name']" />@if ($row['inactive']) <span class="soft">(inativo)</span>@endif</span>
                </span>
                <div class="timeline-track">
                    <span class="timeline-now" style="--at: {{ $now }}" aria-hidden="true"></span>

                    @foreach ($row['bars'] as $bar)
                        <a
                            href="{{ $bar['url'] }}"
                            wire:navigate
                            wire:key="bar-{{ $bar['key'] }}"
                            class="timeline-bar status-{{ $bar['state'] }}"
                            style="grid-column: {{ $bar['from'] + 1 }} / {{ $bar['to'] + 1 }}"
                            aria-label="{{ $bar['description'] }}"
                            title="{{ $bar['description'] }}"
                        >
                            <span class="timeline-code" aria-hidden="true">{{ mb_substr($bar['status'], 0, 1) }}</span>
                            <span class="timeline-text" aria-hidden="true">
                                <span>{{ $bar['status'] }}</span>
                                <span class="timeline-who">{{ $bar['who'] }}</span>
                            </span>
                        </a>
                    @endforeach

                    @if ($row['bars'] === [])
                        <span class="timeline-free soft">livre</span>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
</div>
