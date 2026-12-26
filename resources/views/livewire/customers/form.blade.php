<section>
    <x-page-header
        :title="is_null($customerId) ? 'Novo cliente' : $name"
        :subtitle="match (true) {
            is_null($customerId) => 'Só o que o contrato e a indicação de condutor exigem.',
            $anonymized => 'Os dados pessoais deste cadastro foram apagados.',
            default => 'Ficha com os dados completos. Esta abertura ficou registrada.',
        }"
    >
        <x-slot:actions>
            <x-forms.button :href="route('customers.index')" variant="ghost">Voltar para clientes</x-forms.button>
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p role="status" class="notice notice-success">{{ session('status') }}</p>
    @endif

    @error('form')
        <p role="alert" class="notice notice-danger">{{ $message }}</p>
    @enderror

    @if ($anonymized)
        <x-empty title="Cadastro anonimizado">
            Os dados pessoais foram apagados. Os contratos continuam, sem identificação.
        </x-empty>
    @else
        <form wire:submit="save" class="sheet" novalidate>
            <fieldset class="card grid min-w-0 gap-4">
                <legend class="sr-only">Quem é</legend>
                <h2 class="subtitle">Quem é</h2>

                <x-forms.input wire:model="name" label="Nome completo" maxlength="255" autocomplete="off" required />

                <div class="field-row">
                    <x-forms.input wire:model="cpf" label="CPF" inputmode="numeric" autocomplete="off" required />
                    <x-forms.input wire:model="birth_date" label="Nascimento" type="date" />
                    <x-forms.input wire:model="phone" label="Telefone" type="tel" maxlength="30" autocomplete="off" />
                    <x-forms.input wire:model="email" label="E-mail" type="email" maxlength="255" autocomplete="off" />
                </div>
            </fieldset>

            <div class="grid min-w-0 gap-4">
                <fieldset class="card grid min-w-0 gap-4">
                    <legend class="sr-only">Habilitação</legend>
                    <h2 class="subtitle">Habilitação</h2>

                    <x-forms.input wire:model="cnh_number" label="Número da CNH" inputmode="numeric" autocomplete="off" />

                    <div class="field-row">
                        <x-forms.select wire:model="cnh_category" label="Categoria da CNH">
                            <option value="">Não informada</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category }}">{{ $category }}</option>
                            @endforeach
                        </x-forms.select>

                        <x-forms.input wire:model="cnh_expires_on" label="Validade da CNH" type="date" />
                    </div>
                </fieldset>

                <div>
                    <x-forms.button type="submit">{{ is_null($customerId) ? 'Cadastrar' : 'Salvar alterações' }}</x-forms.button>
                </div>
            </div>
        </form>
    @endif

    @if (! is_null($customerId) && ! $anonymized)
        @can('manage-personal-data')
            <section class="card mt-5 grid gap-3" aria-labelledby="dados-pessoais">
                <h2 id="dados-pessoais" class="subtitle">Dados pessoais (LGPD)</h2>
                <p class="soft">Exportar entrega ao titular um arquivo JSON com o cadastro, as locações e as multas. Anonimizar apaga nome, CPF, CNH, nascimento, telefone e e-mail, e não tem volta.</p>

                @error('anonymize')
                    <p role="alert" class="notice notice-danger">{{ $message }}</p>
                @enderror

                <div class="page-actions">
                    <x-forms.button wire:click="export" variant="outline">Exportar dados</x-forms.button>
                    <x-forms.button wire:click="anonymize" wire:confirm="Anonimizar este cliente? Os dados pessoais são apagados e não há como recuperar." variant="danger">Anonimizar cliente</x-forms.button>
                </div>
            </section>
        @endcan
    @endif
</section>
