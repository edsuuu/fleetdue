<div>
    <x-auth-card title="Esqueci minha senha" subtitle="Informe seu e-mail para receber o link de redefinição.">
        @if (session('status'))
            <p role="status" class="notice notice-success">{{ session('status') }}</p>
        @endif

        <form wire:submit="sendPasswordResetLink" class="grid gap-4">
            <x-forms.input wire:model="email" label="E-mail" type="email" required autofocus autocomplete="email" />

            <x-forms.button type="submit" class="btn-block">Enviar link</x-forms.button>

            <a href="{{ route('login') }}" wire:navigate class="link text-center">Voltar para a entrada</a>
        </form>
    </x-auth-card>
</div>
