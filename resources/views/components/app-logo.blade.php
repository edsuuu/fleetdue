@props([
    'name' => config('app.name'),
])

<a {{ $attributes->class('brand') }}>
    <x-app-logo-icon />
    <span class="truncate-text">{{ $name }}</span>
</a>
