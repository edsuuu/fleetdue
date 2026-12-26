<section>
    <x-page-header title="Usuários" subtitle="Quem entra no sistema. Conta desativada perde o acesso na hora, e o histórico dela fica." />

    @error('users')
        <p role="alert" class="notice notice-danger">{{ $message }}</p>
    @enderror

    @if (! is_null($resetName))
        <form wire:submit="resetPassword" wire:key="password-{{ $resetUserId }}" class="card mb-4 grid gap-4" novalidate x-data x-init="$nextTick(() => $el.querySelector('input').focus())">
            <h2 class="subtitle break-words">Nova senha de {{ $resetName }}</h2>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-forms.input wire:model="new_password" label="Nova senha" type="password" autocomplete="new-password" viewable required />
                <x-forms.input wire:model="new_password_confirmation" label="Repita a nova senha" type="password" autocomplete="new-password" viewable required />
            </div>

            <div class="page-actions">
                <x-forms.button type="submit">Redefinir senha</x-forms.button>
                <x-forms.button wire:click="cancelPassword" variant="ghost">Cancelar</x-forms.button>
            </div>
        </form>
    @endif

    <x-table label="Usuários" :columns="['Nome', 'E-mail', 'Papel', 'Situação', 'Ações']">
        @foreach ($users as $user)
            <tr wire:key="user-{{ $user['id'] }}">
                <td data-label="Nome" class="break-words">{{ $user['name'] }}</td>
                <td data-label="E-mail" class="break-all">{{ $user['email'] }}</td>
                <td data-label="Papel">{{ $user['role'] }}</td>
                <td data-label="Situação">
                    <x-status :state="$user['active'] ? 'open' : 'closed'">{{ $user['active'] ? 'Ativo' : 'Desativado' }}</x-status>
                </td>
                <td data-label="Ações">
                    @if ($user['self'])
                        <span class="soft">Sua conta</span>
                    @else
                        <div class="page-actions justify-end">
                            <x-forms.button wire:click="askPassword({{ $user['id'] }})" variant="outline" aria-label="Redefinir senha de {{ $user['name'] }}">Redefinir senha</x-forms.button>

                            @if ($user['active'])
                                <x-forms.button wire:click="deactivate({{ $user['id'] }})" wire:confirm="Desativar esta conta? A pessoa perde o acesso agora." variant="ghost" aria-label="Desativar {{ $user['name'] }}">Desativar</x-forms.button>
                            @else
                                <x-forms.button wire:click="reactivate({{ $user['id'] }})" variant="ghost" aria-label="Reativar {{ $user['name'] }}">Reativar</x-forms.button>
                            @endif
                        </div>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-table>

    <form wire:submit="create" class="card mt-4 grid gap-4" novalidate aria-labelledby="novo-usuario">
        <h2 id="novo-usuario" class="subtitle">Novo usuário</h2>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-forms.input wire:model="name" label="Nome" maxlength="255" autocomplete="off" required />
            <x-forms.input wire:model="email" label="E-mail (em minúsculas)" type="email" maxlength="255" autocomplete="off" required />

            <div class="grid content-start gap-1 sm:max-lg:col-span-2">
                <x-forms.select wire:model="role" label="Papel" required>
                    @foreach ($roles as $option)
                        <option value="{{ $option }}">{{ $option }}</option>
                    @endforeach
                </x-forms.select>

                <p class="field-hint">Só o gerente vê tarifas, usuários, exportação, anonimização e logs.</p>
            </div>

            <x-forms.input wire:model="password" label="Senha" type="password" autocomplete="new-password" viewable required />
            <x-forms.input wire:model="password_confirmation" label="Repita a senha" type="password" autocomplete="new-password" viewable required />
        </div>

        <div>
            <x-forms.button type="submit">Criar usuário</x-forms.button>
        </div>
    </form>
</section>
