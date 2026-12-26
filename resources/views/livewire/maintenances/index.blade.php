<section>
    <x-page-header title="Manutenções" subtitle="Carro em manutenção fica fora da reserva no período.">
        <x-slot:actions>
            <x-forms.button wire:click="create">Agendar manutenção</x-forms.button>
        </x-slot:actions>
    </x-page-header>

    @if ($serviceDue->isNotEmpty())
        <section class="card mb-4 grid gap-3" aria-labelledby="titulo-revisao">
            <h2 id="titulo-revisao" class="subtitle">Revisão vencida ({{ $serviceDue->count() }})</h2>
            <p class="soft">Depois da revisão, atualize a próxima quilometragem em Frota.</p>

            <ul class="m-0 grid list-none gap-3 p-0 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($serviceDue as $vehicle)
                    <li class="vehicle" wire:key="due-{{ $vehicle['id'] }}">
                        <x-plate :value="$vehicle['plate']" />
                        <span class="grid">
                            <span><x-vehicle-name :value="$vehicle['name']" /></span>
                            <span class="soft"><span class="mono">{{ $vehicle['odometer'] }}&nbsp;km</span>, revisão em <span class="mono">{{ $vehicle['next_service'] }}&nbsp;km</span></span>
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="mb-4 sm:max-w-xs">
        <x-forms.select wire:model.live="show" label="Mostrar">
            <option value="">Em aberto</option>
            <option value="done">Concluídas</option>
        </x-forms.select>
    </div>

    <p wire:loading.delay wire:target="show" role="status" class="soft">Carregando…</p>

    @if ($maintenances->isEmpty())
        <x-empty :title="$show === 'done' ? 'Nenhuma manutenção concluída' : 'Nenhuma manutenção em aberto'">
            O que for agendado aparece aqui e tira o carro da reserva no período.
        </x-empty>
    @else
        <x-table label="Manutenções" :columns="['Placa', 'Veículo', 'Serviço', 'Período', 'Estado', $show === 'done' ? 'Custo' : 'Ações']">
            @foreach ($maintenances as $maintenance)
                <tr wire:key="maintenance-{{ $maintenance['id'] }}">
                    <td data-label="Placa"><x-plate :value="$maintenance['plate']" /></td>
                    <td data-label="Veículo"><span><x-vehicle-name :value="$maintenance['vehicle']" /></span></td>
                    <td data-label="Serviço">
                        <span class="grid">
                            <strong>{{ $maintenance['kind'] }}</strong>
                            @if (filled($maintenance['description']))
                                <span class="soft break-words">{{ $maintenance['description'] }}</span>
                            @endif
                        </span>
                    </td>
                    <td data-label="Período">
                        <span class="mono grid whitespace-nowrap">
                            <span>{{ $maintenance['starts_at'] }}</span>
                            <span class="soft">até {{ $maintenance['ends_at'] }}</span>
                        </span>
                    </td>
                    <td data-label="Estado"><x-status :state="$maintenance['state']">{{ $maintenance['status'] }}</x-status></td>
                    @if ($show === 'done')
                        <td data-label="Custo"><x-money :cents="$maintenance['cost_cents']" /></td>
                    @else
                        <td data-label="Ações">
                            <span class="flex flex-wrap justify-end gap-1">
                                <x-forms.button wire:click="finish({{ $maintenance['id'] }})" aria-label="Concluir manutenção do {{ $maintenance['plate'] }}">Concluir</x-forms.button>
                                <x-forms.button variant="outline" wire:click="edit({{ $maintenance['id'] }})" aria-label="Remarcar manutenção do {{ $maintenance['plate'] }}">Remarcar</x-forms.button>
                                <x-forms.button variant="ghost" wire:click="cancel({{ $maintenance['id'] }})" wire:confirm="Cancelar esta manutenção? O período fica livre." aria-label="Cancelar manutenção do {{ $maintenance['plate'] }}">Cancelar</x-forms.button>
                            </span>
                        </td>
                    @endif
                </tr>
            @endforeach
        </x-table>

        {{ $maintenances->links() }}
    @endif

    <x-dialog id="titulo-agendar" :title="is_null($maintenanceId) ? 'Agendar manutenção' : 'Remarcar manutenção'" when="$wire.dialog === 'schedule'">
        <form wire:submit="save" class="grid gap-4" novalidate>
            @if (is_null($maintenanceId))
                <x-forms.select wire:model="vehicle_id" label="Veículo" autofocus>
                    <option value="">Escolha o veículo</option>
                    @foreach ($vehicles as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </x-forms.select>

                <x-forms.input wire:model="kind" label="Tipo de serviço" list="tipos-de-servico" maxlength="60" />
                <datalist id="tipos-de-servico">
                    <option value="Revisão"></option>
                    <option value="Pneus"></option>
                    <option value="Freios"></option>
                    <option value="Funilaria e pintura"></option>
                    <option value="Mecânica"></option>
                </datalist>

                <x-forms.textarea wire:model="description" label="Descrição (opcional)" rows="3" maxlength="500"></x-forms.textarea>
            @else
                <p class="soft"><x-vehicle-name :value="$subject" /></p>
            @endif

            <x-forms.input wire:model="starts_at" label="Início" type="datetime-local" />
            <x-forms.input wire:model="ends_at" label="Fim previsto" type="datetime-local" />

            <div class="page-actions">
                <x-forms.button type="submit">{{ is_null($maintenanceId) ? 'Agendar' : 'Remarcar' }}</x-forms.button>
                <x-forms.button variant="ghost" wire:click="dismiss">Voltar sem gravar</x-forms.button>
            </div>
        </form>
    </x-dialog>

    <x-dialog id="titulo-concluir" title="Concluir manutenção" when="$wire.dialog === 'complete'">
        <form wire:submit="complete" class="grid gap-4" novalidate>
            <p class="soft"><x-vehicle-name :value="$subject" /></p>

            <x-forms.input wire:model="cost" label="Custo (R$)" inputmode="decimal" autofocus />
            <x-forms.input wire:model="odometer_km" label="Quilometragem na saída da oficina" type="number" min="0" />

            <div class="page-actions">
                <x-forms.button type="submit">Concluir manutenção</x-forms.button>
                <x-forms.button variant="ghost" wire:click="dismiss">Voltar sem gravar</x-forms.button>
            </div>
        </form>
    </x-dialog>
</section>
