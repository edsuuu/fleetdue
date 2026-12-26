<section>
    <x-page-header :title="'Retirada da locação nº '.$rental['id']">
        <x-slot:actions>
            <x-forms.button :href="route('rentals.show', $rental['id'])" variant="ghost">Voltar para a ficha</x-forms.button>
        </x-slot:actions>
    </x-page-header>

    <dl class="card facts mb-4">
        <div>
            <dt>Cliente</dt>
            <dd><a href="{{ route('customers.show', $rental['customer_id']) }}" wire:navigate class="link">{{ $rental['customer'] }}</a></dd>
        </div>
        <div>
            <dt>Veículo</dt>
            <dd class="vehicle"><x-plate :value="$rental['plate']" /> <span><x-vehicle-name :value="$rental['vehicle']" /></span></dd>
        </div>
        <div>
            <dt>Período reservado</dt>
            <dd class="mono">{{ $rental['starts_at'] }} a {{ $rental['ends_at'] }}</dd>
        </div>
    </dl>

    @error('form')
        <p role="alert" class="notice notice-danger">{{ $message }}</p>
    @enderror

    @if (! $reserved)
        <x-empty title="Esta locação não está mais reservada">
            A retirada só é feita uma vez, a partir de uma reserva.

            <x-slot:actions>
                @if ($contract)
                    <x-forms.button :href="route('rentals.contract', $rental['id'])">Abrir contrato</x-forms.button>
                @endif
            </x-slot:actions>
        </x-empty>
    @else
        @if (! is_null($license))
            <p class="notice notice-attention">
                {{ $license }}
                <a href="{{ route('customers.show', $rental['customer_id']) }}" class="underline">Completar o cadastro</a>
            </p>
        @endif

        @if (! is_null($unavailable))
            <form wire:submit="swap" class="card grid gap-4 mb-4" novalidate aria-labelledby="titulo-troca">
                <p class="notice notice-danger m-0">{{ $unavailable }}</p>
                <h2 id="titulo-troca" class="subtitle">Trocar veículo</h2>

                @if ($options === [])
                    <p class="soft">Nenhum outro carro está livre neste período. Volte para a ficha para mudar o período ou cancelar.</p>
                @else
                    <x-forms.select wire:model="vehicle_id" label="Carro livre, da mesma categoria primeiro">
                        <option value="">Escolha o veículo</option>
                        @foreach ($options as $option)
                            <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                        @endforeach
                    </x-forms.select>

                    <div>
                        <x-forms.button type="submit">Trocar e continuar a retirada</x-forms.button>
                    </div>
                @endif
            </form>
        @endif

        <form wire:submit="save" class="sheet" novalidate>
            <div class="grid min-w-0 gap-4">
                @if ($overdue)
                    <div class="card grid gap-3">
                        <p class="notice notice-attention m-0">O fim previsto ({{ $rental['ends_at'] }}) já passou. Combine o novo fim com o cliente.</p>
                        <x-forms.input wire:model.live.blur="ends_at" label="Novo fim" type="datetime-local" required />
                    </div>
                @endif

                @include('livewire.inspections.fields', ['title' => 'Vistoria de retirada', 'floor' => $rental['odometer_km'], 'floorHint' => 'Última registrada'])
            </div>

            <div class="grid min-w-0 gap-4">
                @include('livewire.inspections.photos')

                <x-forms.button type="submit" class="btn-block" wire:loading.attr="disabled" wire:target="photo, save">Concluir retirada</x-forms.button>
            </div>
        </form>
    @endif
</section>
