<x-layout title="Verificação em duas etapas">
    <x-auth-card title="Verificação em duas etapas">
        <div x-data="{ recovery: @js($errors->has('recovery_code')) }">
            <form method="POST" action="{{ route('two-factor.login.store') }}" class="grid gap-4">
                @csrf

                <div x-show="! recovery">
                    <x-forms.input
                        name="code"
                        label="Código do aplicativo autenticador"
                        inputmode="numeric"
                        maxlength="6"
                        autocomplete="one-time-code"
                        autofocus
                        class="control-code"
                        x-bind:disabled="recovery"
                    />
                </div>

                <div x-show="recovery" x-cloak>
                    <x-forms.input name="recovery_code" label="Código de recuperação" autocomplete="one-time-code" x-bind:disabled="! recovery" />
                </div>

                <x-forms.button type="submit" class="btn-block">Continuar</x-forms.button>

                <button type="button" x-on:click="recovery = ! recovery" class="link">
                    <span x-show="! recovery">Usar um código de recuperação</span>
                    <span x-show="recovery" x-cloak>Usar o código do aplicativo</span>
                </button>
            </form>
        </div>
    </x-auth-card>
</x-layout>
