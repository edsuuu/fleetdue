@props(['days', 'rows', 'hours', 'now', 'strip' => false, 'paginated' => false])

{{--
    Grade de uma coluna por hora. A barra diz onde começa e termina; o navegador põe em outra faixa a que se cruza.
    Em faixa (strip) é um carro só, sem régua, e no celular os dias rolam até a barra marcada.
--}}
<div
    style="--hours: {{ $hours }}; --days: {{ count($days) }}; --at: {{ $now ?? 0 }}"
    @if ($strip)
        x-data
        x-init="$refs.region.scrollLeft = ($refs.region.querySelector('[aria-current]')?.offsetLeft ?? 0) - 16"
    @else
        x-data="ruler(@js(['now' => $now, 'days' => array_column($days, 'short'), 'where' => $paginated ? ' nesta página' : '']))"
        x-bind:style="{ '--at': at }"
    @endif
>
    @unless ($strip)
        {{-- Sem JavaScript a régua não aparece e a linha fica em "agora". --}}
        <div class="timeline timeline-ruler" hidden x-bind:hidden="false">
            <div class="timeline-row timeline-scrub">
                <label class="timeline-label" for="regua">
                    <span>Ver até <span class="mono" aria-hidden="true" x-text="label"></span></span>
                    <span class="timeline-summary soft" aria-hidden="true" x-text="summary"></span>
                </label>
                <input
                    type="range"
                    id="regua"
                    min="0"
                    max="{{ $hours - 1 }}"
                    step="1"
                    value="{{ $now }}"
                    x-model.number="at"
                    x-bind:aria-valuetext="`${label}: ${summary}`"
                    x-on:keydown.page-up.prevent="move(24)"
                    x-on:keydown.page-down.prevent="move(-24)"
                />
            </div>
        </div>
    @endunless

    <div {{ $attributes->class('timeline') }} role="region" aria-label="{{ $strip ? 'Agenda do carro' : 'Carros por dia' }}" tabindex="0" x-ref="region">
        <div class="timeline-row timeline-head">
            <span class="timeline-label">
                @if ($strip)
                    <span class="timeline-car timeline-span mono">{{ mb_substr($days[0]['short'], -5) }} a {{ mb_substr($days[count($days) - 1]['short'], -5) }}</span>
                @else
                    <a href="{{ route('fleet.index') }}" wire:navigate class="timeline-car link">Frota</a>
                @endif
            </span>
            <div class="timeline-track" aria-hidden="true">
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
                        <a href="{{ route('today', ['carro' => $row['vehicle_id']]) }}" wire:navigate class="timeline-car"><x-plate :value="$row['plate']" /></a>
                        <span class="timeline-name"><x-vehicle-name :value="$row['name']" />@if ($row['inactive']) <span class="soft">(inativo)</span>@endif</span>
                    </span>
                    <div class="timeline-track">
                        @if (! is_null($now))
                            <span class="timeline-now" aria-hidden="true"></span>
                        @endif

                        @foreach ($row['bars'] as $bar)
                            <a
                                href="{{ $bar['url'] }}"
                                wire:navigate
                                wire:key="bar-{{ $bar['key'] }}"
                                class="timeline-bar status-{{ $bar['state'] }}"
                                style="grid-column: {{ $bar['from'] + 1 }} / {{ $bar['to'] + 1 }}"
                                aria-label="{{ $bar['description'] }}"
                                title="{{ $bar['description'] }}"
                                @if (! is_null($bar['due'])) data-due="{{ $bar['due'] }}" data-state="{{ $bar['state'] }}" @endif
                                @if ($bar['current']) aria-current="true" @endif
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
</div>
