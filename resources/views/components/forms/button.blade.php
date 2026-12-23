@props([
    'variant' => 'primary',
    'type' => 'button',
    'href' => null,
])

@if (is_null($href))
    <button type="{{ $type }}" {{ $attributes->class(['btn', 'btn-'.$variant]) }}>
        {{ $slot }}
    </button>
@else
    <a href="{{ $href }}" wire:navigate {{ $attributes->class(['btn', 'btn-'.$variant]) }}>
        {{ $slot }}
    </a>
@endif
