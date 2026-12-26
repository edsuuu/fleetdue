<section>
    <x-page-header :title="'Locação nº '.$rental['id']">
        <x-slot:actions>
            <x-status :state="$rental['state']" class="self-center">{{ $rental['status'] }}</x-status>
            <x-forms.button :href="route('rentals.index')" variant="ghost">Voltar para locações</x-forms.button>
            @if ($reserved)
                <x-forms.button :href="route('rentals.pickup', $rental['id'])">Fazer retirada</x-forms.button>
            @endif
            @if ($contract)
                <x-forms.button :href="route('rentals.contract', $rental['id'])" variant="outline">Abrir contrato</x-forms.button>
            @endif
            @if ($open)
                <x-forms.button :href="route('rentals.return', $rental['id'])">Fazer devolução</x-forms.button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p role="status" class="notice notice-success">{{ session('status') }}</p>
    @endif

    @error('rental')
        <p role="alert" class="notice notice-danger">{{ $message }}</p>
    @enderror

    <div class="sheet">
        <dl class="card facts">
            <div>
                <dt>Cliente</dt>
                <dd><a href="{{ route('customers.show', $rental['customer_id']) }}" wire:navigate class="link">{{ $rental['customer'] }}</a></dd>
            </div>
            <div>
                <dt>Veículo</dt>
                <dd class="vehicle"><x-plate :value="$rental['plate']" /> <span><x-vehicle-name :value="$rental['vehicle'].', '.$rental['category']" /></span></dd>
            </div>
            <div>
                <dt>Início</dt>
                <dd class="mono">{{ $rental['starts_at'] }}</dd>
            </div>
            <div>
                <dt>{{ $closed ? 'Devolvido em' : 'Fim' }}</dt>
                <dd class="mono">{{ $rental['ends_at'] }}</dd>
            </div>
            @if (! is_null($rental['contracted_ends_at']))
                <div>
                    <dt>Fim combinado</dt>
                    <dd class="mono">{{ $rental['contracted_ends_at'] }}</dd>
                </div>
            @endif
            @if ($closed)
                <div>
                    <dt>Total devido</dt>
                    <dd class="facts-big"><x-money :cents="$rental['total_cents']" /></dd>
                </div>
            @endif
            <div>
                <dt>Valor estimado</dt>
                <dd @class(['facts-big' => ! $closed])><x-money :cents="$rental['estimated_total_cents']" /></dd>
            </div>
            <div>
                <dt>Diária combinada</dt>
                <dd>
                    @foreach ($rental['tiers'] as $days => $cents)
                        <span class="block"><x-money :cents="$cents" /> <span class="soft">{{ $days === 1 ? 'a partir de 1 dia' : 'a partir de '.$days.' dias' }}</span></span>
                    @endforeach
                </dd>
            </div>
            <div>
                <dt>Quilometragem</dt>
                <dd>
                    @if (is_null($rental['km_per_day']))
                        Livre
                    @else
                        {{ $rental['km_per_day'] }} km por diária, depois <x-money :cents="$rental['extra_km_cents']" /> por km
                    @endif
                </dd>
            </div>
            <div>
                <dt>Registrada por</dt>
                <dd>{{ $rental['creator'] }}</dd>
            </div>
        </dl>

        @if ($reserved)
            <div class="grid min-w-0 gap-4">
                <form wire:submit="reschedule" class="card grid gap-4 content-start" novalidate aria-labelledby="titulo-periodo">
                    <h2 id="titulo-periodo" class="subtitle">Alterar período</h2>

                    <div class="field-row">
                        <x-forms.input wire:model="starts_at" label="Início" type="datetime-local" required />
                        <x-forms.input wire:model="ends_at" label="Fim" type="datetime-local" required />
                    </div>

                    <p class="soft">O valor é recalculado com a tarifa combinada.</p>

                    <div>
                        <x-forms.button type="submit">Gravar período</x-forms.button>
                    </div>
                </form>

                <form wire:submit="swap" class="card grid gap-4 content-start" novalidate aria-labelledby="titulo-troca">
                    <h2 id="titulo-troca" class="subtitle">Trocar veículo</h2>

                    @if ($options === [])
                        <p class="soft">Nenhum outro carro está livre neste período.</p>
                        @error('vehicle_id')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    @else
                        <x-forms.select wire:model="vehicle_id" label="Novo veículo, livre no período">
                            <option value="">Escolha o veículo</option>
                            @foreach ($options as $option)
                                <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                            @endforeach
                        </x-forms.select>

                        <p class="soft">O valor combinado não muda, mesmo com outra categoria.</p>

                        <div>
                            <x-forms.button type="submit" variant="outline">Trocar</x-forms.button>
                        </div>
                    @endif
                </form>

                <div>
                    <x-forms.button variant="danger" wire:click="cancel" wire:confirm="Cancelar a reserva? O período fica livre na hora e a reserva não volta.">Cancelar reserva</x-forms.button>
                </div>
            </div>
        @endif

        @if ($closed && $charges !== [])
            <section class="card grid gap-3 min-w-0" aria-labelledby="titulo-lancamentos">
                <h2 id="titulo-lancamentos" class="subtitle">Fechamento</h2>
                <x-charges :lines="$charges" :total="$rental['total_cents']" />
            </section>
        @endif

        @if ($inspections !== [])
            <section @class(['min-w-0', 'sheet-wide' => $closed]) aria-labelledby="titulo-vistorias">
                <h2 id="titulo-vistorias" @class(['subtitle mb-3', 'lg:sr-only' => ! $closed])>Vistorias</h2>
                <div @class(['grid gap-4', 'lg:grid-cols-2' => $closed])>
                    @foreach ($inspections as $inspection)
                        <article class="card grid gap-3 content-start min-w-0">
                            <h3 class="m-0">{{ $inspection['title'] }}</h3>
                            <p class="m-0 flex flex-wrap items-center gap-x-4 gap-y-1"><span class="mono">{{ $inspection['odometer_km'] }} km</span> <x-fuel :value="$inspection['fuel_eighths']" /></p>
                            <p class="soft m-0">Conferido: {{ $inspection['checked'] === [] ? 'nenhum item' : implode(', ', $inspection['checked']) }}</p>
                            @if (! is_null($inspection['notes']))
                                <p class="m-0 break-words">{{ $inspection['notes'] }}</p>
                            @endif

                            @if ($inspection['photos'] === [])
                                <p class="soft m-0">Sem fotos guardadas.</p>
                            @else
                                <x-photo-grid>
                                    @foreach ($inspection['photos'] as $photo)
                                        <li>
                                            <a href="{{ $photo['url'] }}" target="_blank" class="link">
                                                <img src="{{ $photo['url'] }}" loading="lazy" alt="Foto {{ $loop->iteration }}, {{ $inspection['title'] }} (abre em outra aba)" />
                                            </a>
                                            @if (! is_null($photo['caption']))
                                                <span class="soft break-words">{{ $photo['caption'] }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </x-photo-grid>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($fines !== [])
            <section class="sheet-wide min-w-0" aria-labelledby="titulo-multas">
                <h2 id="titulo-multas" class="subtitle mb-3">Multas de trânsito</h2>
                <x-table label="Multas desta locação" :columns="['Infração', 'Auto', 'Valor', 'Estado']">
                    @foreach ($fines as $fine)
                        <tr wire:key="multa-{{ $fine['id'] }}">
                            <td data-label="Infração">
                                <span class="grid min-w-0">
                                    <span class="mono">{{ $fine['infraction_at'] }}</span>
                                    <span class="break-words">{{ $fine['description'] }}</span>
                                </span>
                            </td>
                            <td data-label="Auto" class="mono">{{ $fine['notice_number'] }}</td>
                            <td data-label="Valor"><x-money :cents="$fine['total_cents']" /></td>
                            <td data-label="Estado">{{ $fine['status'] }}</td>
                        </tr>
                    @endforeach
                </x-table>
                <p class="soft mt-3">As multas não entram no total do fechamento. O acompanhamento é em <a href="{{ route('fines.index') }}" wire:navigate class="link">Multas</a>.</p>
            </section>
        @endif
    </div>

    @if (! $reserved)
        <p class="soft mt-4">Período e veículo só mudam enquanto a locação está reservada.</p>
    @endif
</section>
