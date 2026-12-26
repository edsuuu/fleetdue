<section>
    <x-page-header title="Tarifas" subtitle="A diária segue a faixa pela quantidade de dias. Mudar aqui não muda reserva já feita.">
        <x-slot:actions>
            <x-forms.button wire:click="create">Nova categoria</x-forms.button>
        </x-slot:actions>
    </x-page-header>

    @if ($categories->isEmpty())
        <x-empty title="Nenhuma categoria ainda">
            Cadastre a primeira categoria com a diária de 1 dia. Os veículos entram nela depois, em Frota.

            <x-slot:actions>
                <x-forms.button variant="outline" wire:click="create">Cadastrar categoria</x-forms.button>
            </x-slot:actions>
        </x-empty>
    @else
        <x-table label="Categorias e tarifas" :columns="['Categoria', 'Diárias', 'Franquia por dia', 'Km excedente', '1/8 de combustível', 'Veículos', 'Ações']">
            @foreach ($categories as $category)
                <tr wire:key="category-{{ $category['id'] }}">
                    <td data-label="Categoria"><strong>{{ $category['name'] }}</strong></td>
                    <td data-label="Diárias">
                        <span class="grid gap-1">
                            @foreach ($category['tiers'] as $tier)
                                <span class="whitespace-nowrap">
                                    <span class="soft">{{ $tier['min_days'] }}+ {{ $tier['min_days'] === 1 ? 'dia' : 'dias' }}</span>
                                    <x-money :cents="$tier['daily_cents']" />
                                </span>
                            @endforeach
                        </span>
                    </td>
                    <td data-label="Franquia por dia" class="mono">{{ is_null($category['km_per_day']) ? 'Livre' : $category['km_per_day'].' km' }}</td>
                    <td data-label="Km excedente">
                        <x-money :cents="is_null($category['km_per_day']) ? null : $category['extra_km_cents']" />
                    </td>
                    <td data-label="1/8 de combustível"><x-money :cents="$category['fuel_eighth_cents']" /></td>
                    <td data-label="Veículos" class="mono">{{ $category['vehicles'] }}</td>
                    <td data-label="Ações">
                        <x-forms.button variant="outline" wire:click="edit({{ $category['id'] }})" aria-label="Editar {{ $category['name'] }}">Editar</x-forms.button>
                    </td>
                </tr>
            @endforeach
        </x-table>
    @endif

    <x-dialog id="titulo-tarifa" :title="is_null($categoryId) ? 'Nova categoria' : 'Editar categoria'" when="$wire.showForm">
        <form wire:submit="save" class="grid gap-4" novalidate>
            <x-forms.input wire:model="name" label="Nome" maxlength="60" autofocus />

            <fieldset class="grid gap-3">
                <legend class="field-label mb-2">Diárias por faixa de dias</legend>

                @foreach ($tiers as $index => $tier)
                    <div class="-mr-2 grid grid-cols-[5rem_minmax(0,1fr)_auto] items-start gap-2 sm:mr-0 sm:grid-cols-[1fr_1fr_auto]" wire:key="tier-{{ $index }}">
                        <x-forms.input wire:model="tiers.{{ $index }}.min_days" label="A partir de" type="number" min="1" max="365" :readonly="$index === 0" />
                        <x-forms.input wire:model="tiers.{{ $index }}.daily" label="Diária (R$)" inputmode="decimal" />

                        @if ($index === 0)
                            <span class="btn-icon" aria-hidden="true"></span>
                        @else
                            <button type="button" wire:click="removeTier({{ $index }})" class="btn btn-ghost btn-icon mt-6" aria-label="Tirar a faixa {{ $index + 1 }}">
                                <x-icon name="x-mark" />
                            </button>
                        @endif
                    </div>
                @endforeach

                <div>
                    <x-forms.button variant="ghost" wire:click="addTier">Acrescentar faixa</x-forms.button>
                </div>
            </fieldset>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-forms.input wire:model="km_per_day" label="Franquia de km por dia" type="number" min="0" placeholder="Em branco: km livre" />
                <x-forms.input wire:model="extra_km" label="Km excedente (R$)" inputmode="decimal" />
            </div>

            <x-forms.input wire:model="fuel_eighth" label="Cada 1/8 de combustível que faltar (R$)" inputmode="decimal" />

            @error('tiers')
                <p role="alert" class="field-error">{{ $message }}</p>
            @enderror

            <div class="page-actions">
                <x-forms.button type="submit">Gravar categoria</x-forms.button>
                <x-forms.button variant="ghost" wire:click="dismiss">Voltar sem gravar</x-forms.button>
            </div>
        </form>
    </x-dialog>
</section>
