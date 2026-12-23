<div>
    <x-settings.layout current="appearance.edit" heading="Aparência" subheading="A escolha vale neste navegador.">
        <div x-data="{ appearance: window.appearance.current }" role="group" aria-label="Tema" class="segmented">
            @foreach (['light' => ['sun', 'Claro'], 'dark' => ['moon', 'Escuro'], 'system' => ['computer-desktop', 'Sistema']] as $value => [$icon, $label])
                <button
                    type="button"
                    x-on:click="appearance = '{{ $value }}'; window.appearance.set(appearance)"
                    x-bind:aria-pressed="(appearance === '{{ $value }}').toString()"
                    class="btn btn-ghost"
                >
                    <x-icon :name="$icon" class="size-4" />
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </x-settings.layout>
</div>
