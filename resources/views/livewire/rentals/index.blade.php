<section>
    <x-page-header title="Locações">
        <x-slot:actions>
            <x-forms.button :href="route('rentals.create')">Nova reserva</x-forms.button>
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p role="status" class="notice notice-success">{{ session('status') }}</p>
    @endif

    @if ($rentals->isEmpty())
        <x-empty title="Nenhuma locação ainda">
            A primeira reserva aparece aqui com cliente, placa, período e valor estimado.

            <x-slot:actions>
                <x-forms.button :href="route('rentals.create')" variant="outline">Criar a primeira reserva</x-forms.button>
            </x-slot:actions>
        </x-empty>
    @else
        <x-table label="Locações" :columns="['Nº', 'Cliente', 'Veículo', 'Placa', 'Início', 'Fim', 'Estado', 'Valor estimado']">
            @foreach ($rentals as $rental)
                <tr wire:key="rental-{{ $rental['id'] }}">
                    <td data-label="Nº" class="mono"><a href="{{ route('rentals.show', $rental['id']) }}" wire:navigate class="link" aria-label="Abrir a locação nº {{ $rental['id'] }}">{{ $rental['id'] }}</a></td>
                    <td data-label="Cliente">{{ $rental['customer'] }}</td>
                    <td data-label="Veículo"><span><x-vehicle-name :value="$rental['vehicle']" /></span></td>
                    <td data-label="Placa"><x-plate :value="$rental['plate']" /></td>
                    <td data-label="Início" class="mono whitespace-nowrap">{{ $rental['starts_at'] }}</td>
                    <td data-label="Fim" class="mono whitespace-nowrap">{{ $rental['ends_at'] }}</td>
                    <td data-label="Estado"><x-status :state="$rental['state']">{{ $rental['status'] }}</x-status></td>
                    <td data-label="Valor estimado"><x-money :cents="$rental['estimated_total_cents']" /></td>
                </tr>
            @endforeach
        </x-table>

        {{ $rentals->links() }}
    @endif
</section>
