<x-layout>
    <div class="auth-card">
        <div class="auth-band" aria-hidden="true"><x-app-logo-icon />{{ config('app.name') }}</div>

        <div class="auth-body">
            <header>
                <h1>@yield('message')</h1>
                <p>Erro @yield('code')</p>
            </header>

            <a href="{{ url('/') }}" class="btn btn-primary">Voltar ao início</a>
        </div>
    </div>
</x-layout>
