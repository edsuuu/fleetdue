@props(['title', 'subtitle' => null])

<div class="auth-card">
    <div class="auth-band" aria-hidden="true"><x-app-logo-icon />{{ config('app.name') }}</div>

    <div class="auth-body">
        <header>
            <h1>{{ $title }}</h1>

            @if (filled($subtitle))
                <p>{{ $subtitle }}</p>
            @endif
        </header>

        {{ $slot }}
    </div>
</div>
