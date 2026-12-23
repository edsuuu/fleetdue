@props(['title'])

<div {{ $attributes->class('empty') }}>
    <strong>{{ $title }}</strong>

    @if (filled($slot->toHtml()))
        <p>{{ $slot }}</p>
    @endif

    @isset($actions)
        <div class="page-actions">{{ $actions }}</div>
    @endisset
</div>
