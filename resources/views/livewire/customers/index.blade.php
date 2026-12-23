<section>
    <x-page-header title="Clientes" subtitle="O CPF completo só aparece na ficha, e abrir a ficha fica registrado.">
        <x-slot:actions>
            <x-forms.button :href="route('customers.create')">Novo cliente</x-forms.button>
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p role="status" class="notice notice-success">{{ session('status') }}</p>
    @endif

    <search class="mb-4 block max-w-md">
        <x-forms.input wire:model.live.debounce.400ms="search" label="Buscar por nome ou CPF completo" type="search" autocomplete="off" />
    </search>

    <p wire:loading.delay wire:target="search, gotoPage, nextPage, previousPage" role="status" class="soft">Buscando…</p>

    @if ($customers->isEmpty() && $searching)
        <x-empty title="Nenhum cliente encontrado">
            Confira a grafia do nome. Para buscar por CPF, digite os 11 números.
        </x-empty>
    @elseif ($customers->isEmpty())
        <x-empty title="Nenhum cliente cadastrado">
            O cadastro pede nome e CPF. A CNH pode ser preenchida depois, antes da retirada.

            <x-slot:actions>
                <x-forms.button :href="route('customers.create')" variant="outline">Cadastrar o primeiro cliente</x-forms.button>
            </x-slot:actions>
        </x-empty>
    @else
        <x-table label="Clientes" :columns="['Nome', 'CPF', 'Telefone', 'Ficha']">
            @foreach ($customers as $customer)
                <tr wire:key="customer-{{ $customer['id'] }}">
                    <td data-label="Nome" class="break-words">{{ $customer['name'] }}</td>
                    <td data-label="CPF" class="mono whitespace-nowrap">{{ $customer['cpf'] }}</td>
                    <td data-label="Telefone" class="mono">{{ $customer['phone'] }}</td>
                    <td data-label="Ficha">
                        @if ($customer['anonymized'])
                            <x-status state="closed">Anonimizado</x-status>
                        @else
                            <a href="{{ route('customers.show', $customer['id']) }}" class="link" wire:navigate aria-label="Abrir ficha de {{ $customer['name'] }}">Abrir ficha</a>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-table>

        {{ $customers->links() }}
    @endif
</section>
