<section>
    <x-page-header :title="'Devolução da locação nº '.$rental['id']">
        <x-slot:actions>
            @if ($rental['late'])
                <x-status state="late" class="self-center">Atrasada</x-status>
            @endif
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
            <dt>Período combinado</dt>
            <dd class="mono"><span class="whitespace-nowrap">{{ $rental['starts_at'] }} a</span> <span class="whitespace-nowrap">{{ $rental['ends_at'] }}</span></dd>
        </div>
        @if ($open && ! is_null($pickup))
            <div>
                <dt>Como saiu</dt>
                <dd class="flex flex-wrap items-center gap-x-4 gap-y-1"><span class="mono">{{ $pickup['odometer_km'] }} km</span> <x-fuel :value="$pickup['fuel_eighths']" /></dd>
                @if ($pickup['missing'] !== [])
                    <dd class="soft">Não conferido na saída: {{ implode(', ', $pickup['missing']) }}</dd>
                @endif
                @if (! is_null($pickup['notes']))
                    <dd class="soft">{{ $pickup['notes'] }}</dd>
                @endif
            </div>
        @endif
    </dl>

    @if (! $open)
        @error('form')
            <p role="alert" class="notice notice-danger">{{ $message }}</p>
        @enderror

        <x-empty title="Esta locação não está na rua">
            A devolução só é feita uma vez, depois da retirada.

            <x-slot:actions>
                <x-forms.button :href="route('rentals.show', $rental['id'])">Abrir a ficha</x-forms.button>
            </x-slot:actions>
        </x-empty>
    @else
        @if (! is_null($tooSoon))
            <p class="notice notice-attention">{{ $tooSoon }}</p>
        @endif

        <form wire:submit="save" wire:confirm="Encerrar a locação? O valor fica fechado e não dá para desfazer." class="sheet" novalidate>
            <div class="grid min-w-0 gap-4">
                @if ($reached !== [])
                    <fieldset class="card grid gap-4 min-w-0">
                        <legend class="sr-only">Ocupações que o atraso alcançou</legend>
                        <h2 class="subtitle">O atraso alcançou outras ocupações do carro</h2>
                        <p class="notice notice-attention m-0">Resolva cada uma. Tudo é gravado junto com a devolução; antes disso nada muda.</p>

                        @foreach ($reached as $occupation)
                            <div class="reached" wire:key="{{ $occupation['key'] }}">
                                <p class="m-0">
                                    <a href="{{ $occupation['url'] }}" target="_blank" class="link">{{ $occupation['name'] }}<span class="sr-only"> (abre em outra aba)</span></a>, {{ $occupation['detail'] }}
                                    <span class="block soft mono"><span class="whitespace-nowrap">{{ $occupation['starts_at'] }} a</span> <span class="whitespace-nowrap">{{ $occupation['ends_at'] }}</span></span>
                                </p>

                                <x-forms.select wire:model.live="decisions.{{ $occupation['key'] }}" :label="'O que fazer com a '.Str::lcfirst($occupation['name'])">
                                    <option value="">Escolha</option>
                                    @foreach ($occupation['options'] as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </x-forms.select>
                            </div>
                        @endforeach
                    </fieldset>
                @endif

                @include('livewire.inspections.fields', ['title' => 'Vistoria de devolução', 'floor' => $pickup['odometer_km'] ?? 0, 'floorHint' => 'Na retirada'])

                <fieldset class="card grid gap-3 min-w-0">
                    <legend class="sr-only">Avarias</legend>
                    <h2 class="subtitle">Avarias</h2>

                    @if ($damages === [])
                        <p class="soft m-0">Nenhuma avaria lançada. Cada uma entra no fechamento com o valor que você informar.</p>
                    @endif

                    @foreach ($damages as $index => $damage)
                        <div class="damage-row" wire:key="avaria-{{ $index }}">
                            <x-forms.input wire:model.live.blur="damages.{{ $index }}.description" :label="'Avaria '.$loop->iteration" maxlength="120" />
                            <x-forms.input wire:model.live.blur="damages.{{ $index }}.amount" label="Valor (R$)" inputmode="decimal" />
                            <x-forms.button variant="outline" wire:click="removeDamage({{ $index }})">Remover<span class="sr-only"> avaria {{ $loop->iteration }}</span></x-forms.button>
                        </div>
                    @endforeach

                    @error('damages')
                        <p role="alert" class="field-error">{{ $message }}</p>
                    @enderror

                    @if ($canAddDamage)
                        <div>
                            <x-forms.button variant="outline" wire:click="addDamage">Lançar avaria</x-forms.button>
                        </div>
                    @endif
                </fieldset>
            </div>

            <div class="grid min-w-0 gap-4">
                @include('livewire.inspections.photos')

                <section class="card grid gap-3" aria-labelledby="titulo-fechamento">
                    <h2 id="titulo-fechamento" class="subtitle">Fechamento, se devolvido agora</h2>

                    @if (is_null($price))
                        <p class="soft m-0">Informe a quilometragem e o combustível para ver o valor.</p>
                    @else
                        <x-charges :lines="$price['lines']" :total="$price['total_cents']" />
                    @endif
                </section>

                {{-- Junto do botão: em tela de celular o alto do formulário está fora da vista. --}}
                @error('form')
                    <p role="alert" class="notice notice-danger m-0">{{ $message }}</p>
                @enderror

                @if ($errors->any() && ! $errors->has('form'))
                    <p role="alert" class="notice notice-danger m-0">Nada foi gravado: confira os campos marcados acima.</p>
                @endif

                <x-forms.button type="submit" class="btn-block" wire:loading.attr="disabled" wire:target="photo, save">Concluir devolução</x-forms.button>
            </div>
        </form>
    @endif
</section>
