@props(['title', 'subtitle' => null])

<header class="page-header">
    <h1 class="title">{{ $title }}</h1>

    @isset($actions)
        <div class="page-actions">{{ $actions }}</div>
    @endisset

    @if (filled($subtitle))
        <p>{{ $subtitle }}</p>
    @endif
</header>
