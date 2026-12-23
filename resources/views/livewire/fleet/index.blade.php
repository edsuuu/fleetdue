<section>
    <x-page-header title="Frota" subtitle="Veículo desativado sai da reserva e continua no histórico.">
        <x-slot:actions>
            <x-forms.button wire:click="create">Novo veículo</x-forms.button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 max-w-sm">
        <x-forms.input wire:model.live.debounce.300ms="search" label="Buscar por placa, marca ou modelo" type="search" />
    </div>

    <p wire:loading.delay wire:target="search" role="status" class="soft">Buscando…</p>

    @if ($vehicles->isEmpty())
        @if (filled($search))
            <x-empty title="Nenhum veículo encontrado">Confira a placa ou busque pela marca.</x-empty>
        @else
            <x-empty title="Nenhum veículo ainda">
                Cadastre o primeiro carro. Antes, a categoria dele precisa existir em Tarifas.

                <x-slot:actions>
                    <x-forms.button variant="outline" wire:click="create">Cadastrar veículo</x-forms.button>
                </x-slot:actions>
            </x-empty>
        @endif
    @else
        <x-table label="Frota" :columns="['Placa', 'Veículo', 'Categoria', 'Km', 'Próxima revisão', 'Situação', 'Ações']">
            @foreach ($vehicles as $vehicle)
                <tr wire:key="vehicle-{{ $vehicle['id'] }}">
                    <td data-label="Placa"><x-plate :value="$vehicle['plate']" /></td>
                    <td data-label="Veículo">
                        <span class="grid">
                            <strong>{{ $vehicle['name'] }}</strong>
                            <span class="soft">{{ $vehicle['detail'] }}</span>
                        </span>
                    </td>
                    <td data-label="Categoria">{{ $vehicle['category'] }}</td>
                    <td data-label="Km" class="mono">{{ $vehicle['odometer'] }}</td>
                    <td data-label="Próxima revisão">
                        <span class="grid justify-items-end gap-1">
                            <span class="mono">{{ $vehicle['next_service'] }}</span>
                            @if ($vehicle['service_due'])
                                <x-status state="late">Revisão vencida</x-status>
                            @endif
                        </span>
                    </td>
                    <td data-label="Situação">
                        <x-status :state="$vehicle['active'] ? 'open' : 'closed'">{{ $vehicle['active'] ? 'Em circulação' : 'Desativado' }}</x-status>
                    </td>
                    <td data-label="Ações">
                        <x-forms.button variant="outline" wire:click="edit({{ $vehicle['id'] }})" aria-label="Editar {{ $vehicle['name'] }}, placa {{ $vehicle['plate'] }}">Editar</x-forms.button>
                    </td>
                </tr>
            @endforeach
        </x-table>

        {{ $vehicles->links() }}
    @endif

    <x-dialog id="titulo-veiculo" :title="is_null($vehicleId) ? 'Novo veículo' : 'Editar veículo'" when="$wire.showForm">
        <form wire:submit="save" class="grid gap-4" novalidate>
            @if ($categories->isEmpty())
                <p role="status" class="notice notice-attention">Cadastre uma categoria em Tarifas antes do veículo.</p>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <x-forms.input wire:model="plate" label="Placa" placeholder="ABC1D23" maxlength="8" autocapitalize="characters" autofocus />

                <x-forms.select wire:model="category_id" label="Categoria">
                    <option value="">Escolha a categoria</option>
                    @foreach ($categories as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-forms.select>

                <x-forms.input wire:model="brand" label="Marca" maxlength="60" />
                <x-forms.input wire:model="model" label="Modelo" maxlength="60" />
                <x-forms.input wire:model="year" label="Ano" type="number" />
                <x-forms.input wire:model="color" label="Cor" maxlength="30" />
                <x-forms.input wire:model="odometer_km" label="Quilometragem" type="number" min="0" />
                <x-forms.input wire:model="next_service_km" label="Próxima revisão (km)" type="number" min="1" />
            </div>

            @if (! is_null($vehicleId))
                <x-forms.checkbox wire:model="active" label="Em circulação" />
            @else
                @error('active')
                    <p role="alert" class="field-error">{{ $message }}</p>
                @enderror
            @endif

            <div class="page-actions">
                <x-forms.button type="submit">Gravar veículo</x-forms.button>
                <x-forms.button variant="ghost" wire:click="dismiss">Voltar sem gravar</x-forms.button>
            </div>
        </form>
    </x-dialog>
</section>
