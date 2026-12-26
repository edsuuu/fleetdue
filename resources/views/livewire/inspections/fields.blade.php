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
