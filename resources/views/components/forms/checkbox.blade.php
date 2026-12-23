@props([
    'label' => null,
])

<div class="field">
    <label class="check">
        <input type="checkbox" {{ $attributes }} />

        @if (filled($label))
            <span>{{ $label }}</span>
        @endif
    </label>

    @error($attributes->wire('model')->value() ?: $attributes->get('name', 'none'))
        <p class="field-error">{{ $message }}</p>
    @enderror
</div>
