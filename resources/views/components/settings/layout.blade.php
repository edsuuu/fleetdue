@props([
    'current',
    'heading',
    'subheading' => null,
    'items' => [
        'profile.edit' => 'Perfil',
        'security.edit' => 'Segurança',
        'appearance.edit' => 'Aparência',
    ],
])

<section class="max-w-2xl">
    <x-page-header title="Configurações" />

    <nav aria-label="Configurações" class="tabs">
        @foreach ($items as $route => $label)
            <a href="{{ route($route) }}" wire:navigate class="nav-item" @if ($current === $route) aria-current="page" @endif>
                {{ $label }}
            </a>
        @endforeach
    </nav>

    <div class="card">
        <h2 class="subtitle">{{ $heading }}</h2>

        @if (filled($subheading))
            <p class="soft mt-1">{{ $subheading }}</p>
        @endif

        <div class="mt-5">
            {{ $slot }}
        </div>
    </div>
</section>
