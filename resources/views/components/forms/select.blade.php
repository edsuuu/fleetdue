@props([
    'label' => null,
])

<div class="field">
    <label>
        @if (filled($label))
            <span class="field-label">{{ $label }}</span>
        @endif

        <select
            @error($attributes->wire('model')->value() ?: $attributes->get('name', 'none'))
                aria-invalid="true"
                aria-describedby="erro-{{ $attributes->wire('model')->value() ?: $attributes->get('name') }}"
            @enderror
            {{ $attributes->class('control') }}
        >
            {{ $slot }}
        </select>
    </label>

    @error($attributes->wire('model')->value() ?: $attributes->get('name', 'none'))
        <p class="field-error" id="erro-{{ $attributes->wire('model')->value() ?: $attributes->get('name') }}">{{ $message }}</p>
    @enderror
</div>
