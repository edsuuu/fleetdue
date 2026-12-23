@props([
    'label' => null,
    'type' => 'text',
    'viewable' => false,
])

<div class="field" @if ($viewable) x-data="{ visible: false }" @endif>
    <label>
        @if (filled($label))
            <span class="field-label">{{ $label }}</span>
        @endif

        <span class="control-wrap">
            <input
                @if ($viewable)
                    x-bind:type="visible ? 'text' : 'password'"
                @endif
                type="{{ $type }}"
                @error($attributes->wire('model')->value() ?: $attributes->get('name', 'none'))
                    aria-invalid="true"
                    aria-describedby="erro-{{ $attributes->wire('model')->value() ?: $attributes->get('name') }}"
                @enderror
                {{ $attributes->class('control') }}
            />

            @if ($viewable)
                <button type="button" x-on:click="visible = ! visible" x-bind:aria-label="visible ? 'Esconder senha' : 'Mostrar senha'" aria-label="Mostrar senha" class="control-toggle">
                    <x-icon name="eye" x-show="! visible" class="size-4" />
                    <x-icon name="eye-slash" x-show="visible" x-cloak class="size-4" />
                </button>
            @endif
        </span>
    </label>

    @error($attributes->wire('model')->value() ?: $attributes->get('name', 'none'))
        <p class="field-error" id="erro-{{ $attributes->wire('model')->value() ?: $attributes->get('name') }}">{{ $message }}</p>
    @enderror
</div>
