@props(['rows'])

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
