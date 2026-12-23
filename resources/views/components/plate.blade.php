@props(['value'])

<span {{ $attributes->class('plate') }}>
    <span class="plate-band" aria-hidden="true">BRASIL</span>
    <span class="plate-chars">{{ \App\Domain\Plate::format($value) }}</span>
</span>
