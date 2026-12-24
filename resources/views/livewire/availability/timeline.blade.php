<section class="mb-6" aria-labelledby="titulo-linha">
    <h2 id="titulo-linha" class="subtitle mb-2">Linha do tempo, próximos {{ count($days) }} dias</h2>

    <p wire:loading.delay role="status" class="soft">Carregando…</p>

    @if ($rows->isEmpty())
        <x-empty title="Nenhum veículo na frota">
            Cadastre o primeiro carro para acompanhar as reservas dele aqui.

            <x-slot:actions>
                <x-forms.button :href="route('fleet.index')" variant="outline">Ir para a frota</x-forms.button>
            </x-slot:actions>
        </x-empty>
    @else
        <x-timeline :days="$days" :rows="$rows->items()" :hours="$hours" :now="$now" />

        {{ $rows->links() }}

        <details class="timeline-as-table" wire:ignore.self>
            <summary>Ver em tabela</summary>

            <x-table label="Ocupações dos próximos dias" :columns="['Veículo', 'Ocupação', 'Cliente ou serviço', 'Início', 'Fim', 'Estado']">
                @foreach ($rows as $row)
                    @forelse ($row['bars'] as $bar)
                        <tr wire:key="line-{{ $bar['key'] }}">
                            <td data-label="Veículo"><x-plate :value="$row['plate']" /></td>
                            <td data-label="Ocupação"><a href="{{ $bar['url'] }}" wire:navigate class="link whitespace-nowrap">{{ ucfirst($bar['what']) }}</a></td>
                            <td data-label="Cliente ou serviço">{{ $bar['who'] }}</td>
                            <td data-label="Início" class="mono whitespace-nowrap">{{ $bar['starts_at'] }}</td>
                            <td data-label="Fim" class="mono whitespace-nowrap">{{ $bar['ends_at'] }}</td>
                            <td data-label="Estado"><x-status :state="$bar['state']">{{ $bar['status'] }}</x-status></td>
                        </tr>
                    @empty
                        <tr wire:key="line-free-{{ $row['vehicle_id'] }}">
                            <td data-label="Veículo"><x-plate :value="$row['plate']" /></td>
                            <td data-label="Ocupação" colspan="5">Livre no período</td>
                        </tr>
                    @endforelse
                @endforeach
            </x-table>
        </details>
    @endif
</section>
