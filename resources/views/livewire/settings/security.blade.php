<div>
    <x-settings.layout current="security.edit" heading="Trocar senha" subheading="Use uma senha longa, que você não use em outro lugar.">
        <form method="POST" wire:submit="updatePassword" class="grid gap-4">
            <x-forms.input wire:model="current_password" label="Senha atual" type="password" required autocomplete="current-password" viewable />

            <x-forms.input wire:model="password" label="Nova senha" type="password" required autocomplete="new-password" viewable />

            <x-forms.input wire:model="password_confirmation" label="Repita a nova senha" type="password" required autocomplete="new-password" viewable />

            <div>
                <x-forms.button type="submit" data-test="update-password-button">Salvar</x-forms.button>
            </div>
        </form>

        <x-slot:more>
            @if ($canManageTwoFactor)
                <section class="card sheet mt-4" aria-labelledby="titulo-verificacao">
                    <div>
                        <h2 id="titulo-verificacao" class="subtitle">Verificação em duas etapas</h2>
                        <p class="soft mt-1">
                            @if ($twoFactorEnabled)
                                Ligada. Na entrada, o sistema pede o código do aplicativo autenticador do seu celular.
                            @else
                                Desligada. Ao ligar, a entrada passa a pedir um código do aplicativo autenticador do seu celular.
                            @endif
                        </p>
                    </div>

                    <div class="grid min-w-0 gap-5">
                        @if ($twoFactorEnabled)
                            <div>
                                <x-forms.button variant="danger" wire:click="disable">Desligar verificação</x-forms.button>
                            </div>

                            <livewire:settings.two-factor.recovery-codes :$requiresConfirmation />
                        @else
                            <div>
                                <x-forms.button wire:click="enable">Ligar verificação</x-forms.button>
                            </div>
                        @endif
                    </div>
                </section>

                <dialog
                    class="dialog"
                    wire:ignore.self
                    x-data
                    x-effect="$wire.showModal ? ($el.open || $el.showModal()) : $el.close()"
                    x-on:cancel.prevent="$wire.closeModal()"
                    aria-labelledby="titulo-duas-etapas"
                >
                    <div class="grid gap-4">
                        <div class="dialog-head">
                            <h3 id="titulo-duas-etapas" class="subtitle">{{ $this->modalConfig['title'] }}</h3>

                            <button type="button" x-on:click="$wire.closeModal()" aria-label="Fechar" class="btn btn-ghost btn-icon">
                                <x-icon name="x-mark" />
                            </button>
                        </div>

                        <p class="soft">{{ $this->modalConfig['description'] }}</p>

                        @if ($showVerificationStep)
                            <div class="grid gap-4" x-data x-init="$nextTick(() => $el.querySelector('input')?.focus())">
                                <x-forms.input
                                    wire:model="code"
                                    name="code"
                                    type="text"
                                    inputmode="numeric"
                                    maxlength="6"
                                    autocomplete="one-time-code"
                                    aria-label="Código de 6 dígitos"
                                    class="control-code"
                                />

                                <div class="grid grid-cols-2 gap-3">
                                    <x-forms.button variant="outline" wire:click="resetVerification">Voltar</x-forms.button>
                                    <x-forms.button wire:click="confirmTwoFactor" x-bind:disabled="$wire.code.length < 6">Confirmar</x-forms.button>
                                </div>
                            </div>
                        @else
                            @error('setupData')
                                <p role="alert" class="notice notice-danger">{{ $message }}</p>
                            @enderror

                            <div class="qr">
                                @empty($qrCodeSvg)
                                    <span class="spinner" role="status" aria-label="Gerando o código"></span>
                                @else
                                    {!! $qrCodeSvg !!}
                                @endempty
                            </div>

                            <x-forms.button class="btn-block" :disabled="$errors->has('setupData')" wire:click="showVerificationIfNecessary">
                                {{ $this->modalConfig['buttonText'] }}
                            </x-forms.button>

                            @if (filled($manualSetupKey))
                                <div
                                    class="grid gap-2"
                                    x-data="{
                                        copied: false,
                                        async copy() {
                                            try {
                                                await navigator.clipboard.writeText(this.$refs.key.value);
                                                this.copied = true;
                                                setTimeout(() => this.copied = false, 1500);
                                            } catch (error) {
                                                console.warn('[WARN] falha ao copiar a chave para a área de transferência', error);
                                            }
                                        }
                                    }"
                                >
                                    <label class="grid gap-1">
                                        <span class="soft">Ou digite a chave no aplicativo</span>
                                        <input type="text" readonly value="{{ $manualSetupKey }}" x-ref="key" class="control mono" />
                                    </label>

                                    <div class="flex items-center gap-3">
                                        <x-forms.button variant="outline" x-on:click="copy()">
                                            <x-icon name="document-duplicate" class="size-4" />
                                            Copiar chave
                                        </x-forms.button>

                                        <span role="status" x-text="copied ? 'Copiada' : ''"></span>
                                    </div>
                                </div>
                            @endif
                        @endif
                    </div>
                </dialog>
            @endif
        </x-slot:more>
    </x-settings.layout>
</div>
