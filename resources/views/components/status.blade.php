@props(['state'])

<span {{ $attributes->class(['status', 'status-'.$state]) }}>{{ $slot }}</span>
