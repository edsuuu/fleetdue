<section>
    <x-page-header title="Multas" subtitle="A placa e a hora da infração apontam quem estava com o carro.">
        <x-slot:actions>
            <x-forms.button wire:click="create">Lançar multa</x-forms.button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 sm:max-w-xs">
        <x-forms.select wire:model.live="filter" label="Estado">
            <option value="">Todos</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}">{{ $status->label() }}</option>
            @endforeach
        </x-forms.select>
    </div>

    <p wire:loading.delay wire:target="filter" role="status" class="soft">Carregando…</p>

    @if ($fines->isEmpty())
        <x-empty :title="filled($filter) ? 'Nenhuma multa com esse estado' : 'Nenhuma multa lançada'">
            Quando o auto chegar, lance com a placa e a data da infração.
        </x-empty>
    @else
        <x-table label="Multas" :columns="['Infração', 'Placa', 'Responsável', 'Valor', 'Vencimento', 'Estado', 'Ações']">
            @foreach ($fines as $fine)
                <tr wire:key="fine-{{ $fine['id'] }}">
                    <td data-label="Infração">
                        <span class="grid">
                            <strong class="mono">{{ $fine['infraction_at'] }}</strong>
                            <span class="break-words">{{ $fine['description'] }}</span>
                            <span class="soft mono">{{ $fine['notice_number'] }}</span>
                        </span>
                    </td>
                    <td data-label="Placa"><x-plate :value="$fine['plate']" /></td>
                    <td data-label="Responsável">
                        @if (is_null($fine['rental_id']))
                            <span class="soft">Sem locação no momento</span>
                        @else
                            <span class="grid">
                                <span>{{ $fine['customer'] }}</span>
                                <span class="soft">Locação nº {{ $fine['rental_id'] }}</span>
                            </span>
                        @endif
                    </td>
                    <td data-label="Valor">
                        <span class="grid">
                            <x-money :cents="$fine['total_cents']" />
                            @if ($fine['admin_fee_cents'] > 0)
                                <span class="soft">taxa de <x-money :cents="$fine['admin_fee_cents']" /></span>
                            @endif
                        </span>
                    </td>
                    <td data-label="Vencimento" class="mono whitespace-nowrap">{{ $fine['due_on'] }}</td>
                    <td data-label="Estado"><x-status :state="$fine['state']">{{ $fine['status']->label() }}</x-status></td>
                    <td data-label="Ações">
                        <span class="flex flex-wrap justify-end gap-1">
                            @if (! is_null($fine['next']))
                                <x-forms.button variant="outline" wire:click="{{ $fine['next'][0] }}({{ $fine['id'] }})" wire:confirm="{{ $fine['next'][1] }}: a multa não volta ao estado anterior. Continuar?" aria-label="{{ $fine['next'][1] }}: auto {{ $fine['notice_number'] }}">{{ $fine['next'][1] }}</x-forms.button>
                            @endif
                            @if ($fine['state'] === 'maintenance')
                                <x-forms.button variant="ghost" wire:click="discard({{ $fine['id'] }})" wire:confirm="Excluir este lançamento? Use só para corrigir erro de digitação." aria-label="Excluir auto {{ $fine['notice_number'] }}">Excluir</x-forms.button>
                            @endif
                        </span>
                    </td>
                </tr>
            @endforeach
        </x-table>

        {{ $fines->links() }}
    @endif

    <x-dialog id="titulo-multa" title="Lançar multa" when="$wire.showForm">
        <form wire:submit="save" class="grid gap-4" novalidate>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-forms.input wire:model="plate" label="Placa" maxlength="8" autocapitalize="characters" autofocus />
                <x-forms.input wire:model="infraction_at" label="Data e hora da infração" type="datetime-local" />
                <x-forms.input wire:model="notice_number" label="Auto de infração" maxlength="40" />
                <x-forms.input wire:model="due_on" label="Vencimento" type="date" />
            </div>

            <x-forms.input wire:model="description" label="Descrição da infração" maxlength="200" />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-forms.input wire:model="amount" label="Valor da multa (R$)" inputmode="decimal" />
                <x-forms.input wire:model="admin_fee" label="Taxa administrativa (R$)" inputmode="decimal" />
            </div>

            <div class="page-actions">
                <x-forms.button type="submit">Lançar multa</x-forms.button>
                <x-forms.button variant="ghost" wire:click="dismiss">Voltar sem gravar</x-forms.button>
            </div>
        </form>
    </x-dialog>
</section>
