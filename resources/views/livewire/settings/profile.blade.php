<div>
    <x-settings.layout current="profile.edit" heading="Perfil" subheading="Seu nome e o e-mail usado para entrar.">
        <form wire:submit="updateProfileInformation" class="grid gap-4">
            <x-forms.input wire:model="name" label="Nome" type="text" required autocomplete="name" />

            <x-forms.input wire:model="email" label="E-mail" type="email" required autocomplete="email" />

            <div>
                <x-forms.button type="submit">Salvar</x-forms.button>
            </div>
        </form>
    </x-settings.layout>
</div>
