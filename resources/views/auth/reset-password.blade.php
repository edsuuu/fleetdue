<x-layout title="Redefinir senha">
    <x-auth-card title="Redefinir senha">
        <form method="POST" action="{{ route('password.update') }}" class="grid gap-4">
            @csrf
            <input type="hidden" name="token" value="{{ request()->route('token') }}">

            <x-forms.input name="email" :value="old('email', request()->string('email')->toString())" label="E-mail" type="email" required autocomplete="email" />

            <x-forms.input name="password" label="Nova senha" type="password" required autofocus autocomplete="new-password" viewable />

            <x-forms.input name="password_confirmation" label="Repita a nova senha" type="password" required autocomplete="new-password" viewable />

            <x-forms.button type="submit" class="btn-block">Redefinir senha</x-forms.button>
        </form>
    </x-auth-card>
</x-layout>
