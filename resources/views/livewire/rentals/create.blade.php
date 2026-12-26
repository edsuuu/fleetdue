<section>
    <x-page-header title="Nova reserva" subtitle="O valor estimado usa a tarifa da categoria no momento da reserva.">
        <x-slot:actions>
            <x-forms.button :href="route('rentals.index')" variant="ghost">Voltar para locações</x-forms.button>
        </x-slot:actions>
    </x-page-header>

    @if ($customers->isEmpty() || $vehicles->isEmpty())
        <p role="status" class="notice notice-attention">Para reservar é preciso ter ao menos um cliente e um veículo ativo cadastrados.</p>
    @endif

    <form wire:submit="reserve" class="card sheet">
        <div class="grid min-w-0 gap-4">
            <x-forms.select wire:model="customer_id" label="Cliente" required>
                <option value="">Escolha o cliente</option>
                @foreach ($customers as $id => $label)
                    <option value="{{ $id }}">{{ $label }}</option>
                @endforeach
            </x-forms.select>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-forms.input wire:model="starts_at" label="Início" type="datetime-local" required />
                <x-forms.input wire:model="ends_at" label="Fim" type="datetime-local" required />
            </div>
        </div>

        <div class="grid min-w-0 gap-4">
            <x-forms.select wire:model="vehicle_id" label="Veículo" required>
                <option value="">Escolha o veículo</option>
                @foreach ($vehicles as $id => $label)
                    <option value="{{ $id }}">{{ $label }}</option>
                @endforeach
            </x-forms.select>

            <div class="lg:mt-7">
                <x-forms.button type="submit">Reservar</x-forms.button>
            </div>
        </div>
    </form>
</section>
