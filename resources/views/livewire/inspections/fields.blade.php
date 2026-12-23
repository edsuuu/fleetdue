{{-- Campos do trait FillsInspection. Quem inclui passa title, floor e floorHint. --}}
<fieldset class="card grid gap-4 min-w-0">
    <legend class="sr-only">{{ $title }}</legend>
    <h2 class="subtitle">{{ $title }}</h2>

    <x-forms.input wire:model.live.blur="odometer_km" label="Quilometragem no painel" type="number" inputmode="numeric" min="{{ $floor }}" required />
    <p class="field-hint -mt-3">{{ $floorHint }}: <span class="mono">{{ $floor }} km</span></p>

    <x-fuel editable wire:model.live="fuel_eighths" :value="$fuel" />

    <fieldset class="checklist">
        <legend>Conferido no carro</legend>
        @foreach ($items as $item => $label)
            <x-forms.checkbox wire:model="checklist" value="{{ $item }}" :label="$label" />
        @endforeach
    </fieldset>

    <x-forms.textarea wire:model="notes" label="Observações (riscos, amassados, objetos)" rows="3" maxlength="2000" />
</fieldset>

<div
    class="card grid gap-3"
    x-data="{ progress: null }"
    x-on:livewire-upload-start="progress = 0"
    x-on:livewire-upload-progress="progress = $event.detail.progress"
    x-on:livewire-upload-finish="progress = null"
    x-on:livewire-upload-error="progress = null"
>
    <h2 class="subtitle">Fotos <span class="soft mono">{{ count($grid) }}/{{ $minimum }}</span></h2>

    @if (! is_null($limitProblem))
        <p role="alert" class="notice notice-danger m-0">{{ $limitProblem }}</p>
    @endif

    <p class="soft">Ao menos {{ $minimum }}, no máximo {{ $maximum }}: frente, traseira, as duas laterais e o que tiver de avaria.</p>

    @if ($grid === [])
        <p class="soft">Nenhuma foto enviada ainda.</p>
    @else
        <x-photo-grid>
            @foreach ($grid as $photo)
                <li wire:key="foto-{{ $photo['key'] }}">
                    <img src="{{ $photo['url'] }}" alt="Foto {{ $loop->iteration }} da vistoria" />
                    <input type="text" wire:model="captions.{{ $photo['key'] }}" class="control" maxlength="120" placeholder="Legenda" aria-label="Legenda da foto {{ $loop->iteration }}" />
                    <button type="button" wire:click="removePhoto('{{ $photo['name'] }}')" class="btn btn-outline">Remover<span class="sr-only"> foto {{ $loop->iteration }}</span></button>
                </li>
            @endforeach
        </x-photo-grid>
    @endif

    <div class="field">
        <label>
            <span class="field-label">Tirar ou escolher uma foto</span>
            <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" capture="environment" class="control" x-on:click="$el.value = ''" x-bind:disabled="progress !== null" />
        </label>
    </div>

    <p x-show="progress !== null" x-cloak class="soft" role="status">Enviando foto: <span class="mono" x-text="progress + '%'"></span></p>

    @error('photo')
        <p role="alert" class="field-error">{{ $message }}</p>
    @enderror

    @error('photos')
        <p role="alert" class="field-error">{{ $message }}</p>
    @enderror

    @error('captions.*')
        <p role="alert" class="field-error">{{ $message }}</p>
    @enderror
</div>
