@props(['title', 'subtitle' => null])

<header class="page-header">
    <div>
        <h1 class="title">{{ $title }}</h1>

        @if (filled($subtitle))
            <p>{{ $subtitle }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="page-actions">{{ $actions }}</div>
    @endisset
</header>
