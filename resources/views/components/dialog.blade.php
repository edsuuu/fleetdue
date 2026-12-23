@props(['id', 'title', 'when'])

{{-- Diálogo nativo aberto pelo estado do componente, que precisa ter a ação dismiss(). --}}
<dialog
    class="dialog"
    wire:ignore.self
    x-data
    x-effect="{{ $when }} ? ($el.open || $el.showModal()) : $el.close()"
    x-on:cancel.prevent="$wire.dismiss()"
    aria-labelledby="{{ $id }}"
>
    <div class="grid gap-4">
        <div class="dialog-head">
            <h2 id="{{ $id }}" class="subtitle">{{ $title }}</h2>

            <button type="button" x-on:click="$wire.dismiss()" aria-label="Fechar" class="btn btn-ghost btn-icon">
                <x-icon name="x-mark" />
            </button>
        </div>

        {{ $slot }}
    </div>
</dialog>
