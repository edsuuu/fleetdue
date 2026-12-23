<div class="grid gap-3" x-data="{ showRecoveryCodes: false }">
    <h3 class="subtitle">Códigos de recuperação</h3>

    <p class="soft">Servem para entrar se você perder o celular. Cada um vale uma vez: guarde num lugar seguro.</p>

    <div class="flex flex-wrap gap-3">
        <x-forms.button variant="outline" x-on:click="showRecoveryCodes = ! showRecoveryCodes" x-bind:aria-expanded="showRecoveryCodes.toString()" aria-controls="recovery-codes-section">
            <x-icon name="eye" class="size-4" />
            <span x-text="showRecoveryCodes ? 'Esconder códigos' : 'Ver códigos'">Ver códigos</span>
        </x-forms.button>

        @if (filled($recoveryCodes))
            <x-forms.button x-show="showRecoveryCodes" x-cloak variant="filled" wire:click="regenerateRecoveryCodes">
                <x-icon name="arrow-path" class="size-4" />
                Gerar novos
            </x-forms.button>
        @endif
    </div>

    <div x-show="showRecoveryCodes" x-cloak id="recovery-codes-section">
        @error('recoveryCodes')
            <p role="alert" class="notice notice-danger">{{ $message }}</p>
        @enderror

        @if (filled($recoveryCodes))
            <ul class="codes" aria-label="Códigos de recuperação">
                @foreach ($recoveryCodes as $code)
                    <li>{{ $code }}</li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
