<section class="mb-6">
    <x-page-header title="Disponibilidade" subtitle="Carros livres no período inteiro, com o valor estimado pela tarifa de hoje." />

    <form wire:submit="search" class="card field-row" novalidate>
        <x-forms.input wire:model="starts_at" label="Início" type="datetime-local" required />
        <x-forms.input wire:model="ends_at" label="Fim" type="datetime-local" required />

        <x-forms.select wire:model="category_id" label="Categoria">
            <option value="">Todas</option>
            @foreach ($categories as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </x-forms.select>

        <x-forms.button type="submit">Buscar</x-forms.button>
    </form>

    <div aria-live="polite" class="mt-4">
        <p wire:loading.delay wire:target="search" class="soft">Buscando…</p>

        @if (! is_null($results))
            @if ($results === [])
                <x-empty title="Nenhum carro livre no período">
                    Nada livre {{ $period }}. Mude as datas ou a categoria. A linha do tempo abaixo mostra quando cada carro volta.
                </x-empty>
            @else
                <p class="mb-2 text-balance"><strong>{{ count($results) === 1 ? '1 carro livre' : count($results).' carros livres' }}</strong> <span class="soft">{{ $period }}</span></p>

                <x-table label="Carros livres" :columns="['Veículo', 'Placa', 'Categoria', 'Valor estimado', 'Ação']">
                    @foreach ($results as $result)
                        <tr wire:key="free-{{ $result['id'] }}">
                            <td data-label="Veículo"><span><x-vehicle-name :value="$result['name']" /></span></td>
                            <td data-label="Placa"><x-plate :value="$result['plate']" /></td>
                            <td data-label="Categoria">{{ $result['category'] }}</td>
                            <td data-label="Valor estimado">
                                @if (is_null($result['estimate_cents']))
                                    <span class="soft">Sem tarifa</span>
                                @else
                                    <x-money :cents="$result['estimate_cents']" />
                                @endif
                            </td>
                            <td data-label="Ação">
                                @if (! is_null($result['url']))
                                    <x-forms.button :href="$result['url']" variant="outline" aria-label="Reservar {{ $result['name'] }}, placa {{ $result['plate'] }}">Reservar</x-forms.button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-table>
            @endif
        @endif
    </div>
</section>
