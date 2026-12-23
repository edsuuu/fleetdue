<x-layout title="Entrar">
    <x-auth-card title="Entrar" subtitle="Acesso da equipe da locadora.">
        @if (session('status'))
            <p role="status" class="notice notice-success">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('login.store') }}" class="grid gap-4">
            @csrf

            <x-forms.input name="email" :value="old('email')" label="E-mail" type="email" required autofocus autocomplete="email" />

            <x-forms.input name="password" label="Senha" type="password" required autocomplete="current-password" viewable />

            <x-forms.checkbox name="remember" label="Manter conectado" />

            <x-forms.button type="submit" class="btn-block">Entrar</x-forms.button>

            <a href="{{ route('password.request') }}" wire:navigate class="link text-center">Esqueci minha senha</a>
        </form>
    </x-auth-card>
</x-layout>
