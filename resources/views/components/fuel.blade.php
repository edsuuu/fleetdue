@props([
    'value' => null,
    'label' => 'Combustível',
    'editable' => false,
])

@if ($editable)
    <div {{ $attributes->whereDoesntStartWith('wire:model')->class('field') }}>
        <fieldset class="fuel-input">
            <legend>{{ $label }} (oitavos no tanque)</legend>

            <div class="fuel-options">
                @foreach (range(0, 8) as $eighth)
                    <label>
                        <input type="radio" name="{{ $attributes->wire('model')->value() ?: 'fuel' }}" value="{{ $eighth }}" @checked($value === $eighth) {{ $attributes->whereStartsWith('wire:model') }} />
                        {{ $eighth }}
                    </label>
                @endforeach
            </div>
        </fieldset>

        @error($attributes->wire('model')->value() ?: 'fuel')
            <p class="field-error">{{ $message }}</p>
        @enderror
    </div>
@else
    <span {{ $attributes->class('fuel') }} role="img" aria-label="{{ $label }}: {{ is_null($value) ? 'não informado' : $value.' de 8' }}">
        <span class="fuel-bar">
            @foreach (range(1, 8) as $eighth)
                <i @if ($value >= $eighth) data-full @endif></i>
            @endforeach
        </span>
        <span class="mono">{{ is_null($value) ? '—' : $value.'/8' }}</span>
    </span>
@endif
