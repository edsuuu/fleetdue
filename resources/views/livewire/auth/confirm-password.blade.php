<div>
    <x-auth-card title="Confirmar senha" subtitle="Esta é uma área protegida. Digite sua senha para continuar.">
        <form wire:submit="confirmPassword" class="grid gap-4">
            <x-forms.input wire:model="password" label="Senha" type="password" required autocomplete="current-password" autofocus viewable />

            <x-forms.button type="submit" class="btn-block">Confirmar</x-forms.button>

            <a href="{{ route('home') }}" wire:navigate class="link text-center">Voltar ao início</a>
        </form>
    </x-auth-card>
</div>
