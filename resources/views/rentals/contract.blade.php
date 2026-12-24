{{-- Documento de papel: sempre no tema claro, sem menu. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Contrato nº {{ $rental['id'] }} - {{ $company['name'] }}</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @vite(['resources/css/app.css'])
    </head>
    <body class="contract-page">
        <nav class="contract-actions" aria-label="Ações do contrato">
            <a href="{{ route('rentals.show', $rental['id']) }}" class="btn btn-outline">Voltar para a locação</a>
            <button type="button" class="btn btn-primary" onclick="window.print()">Imprimir ou salvar PDF</button>
        </nav>

        <main class="contract">
            @if (session('status'))
                <p class="notice notice-success contract-status" role="status">{{ session('status') }}</p>
            @endif

            <header class="contract-head">
                <div>
                    <h1>Contrato de locação de veículo</h1>
                    <p><strong>{{ $company['name'] }}</strong></p>
                    @foreach (['document' => 'CNPJ/CPF', 'address' => 'Endereço', 'phone' => 'Telefone'] as $field => $label)
                        @if ($company[$field] !== '')
                            <p>{{ $label }}: {{ $company[$field] }}</p>
                        @endif
                    @endforeach
                </div>
                <p class="contract-number mono">nº {{ $rental['id'] }}</p>
            </header>

            <section>
                <h2>Cliente (locatário e condutor)</h2>
                <dl class="contract-facts">
                    <div><dt>Nome</dt><dd>{{ $customer['name'] }}</dd></div>
                    <div><dt>CPF</dt><dd class="mono">{{ $customer['cpf'] ?? '—' }}</dd></div>
                    <div><dt>CNH</dt><dd class="mono">{{ $customer['cnh_number'] ?? '—' }}</dd></div>
                    <div><dt>Categoria e validade da CNH</dt><dd>{{ $customer['cnh_category'] ?? '—' }}, até {{ $customer['cnh_expires_on'] ?? '—' }}</dd></div>
                    <div><dt>Nascimento</dt><dd>{{ $customer['birth_date'] ?? '—' }}</dd></div>
                    <div><dt>Telefone</dt><dd>{{ $customer['phone'] ?? '—' }}</dd></div>
                    <div><dt>E-mail</dt><dd>{{ $customer['email'] ?? '—' }}</dd></div>
                </dl>
            </section>

            <section>
                <h2>Veículo</h2>
                <dl class="contract-facts">
                    <div><dt>Placa</dt><dd class="mono">{{ $vehicle['plate'] }}</dd></div>
                    <div><dt>Modelo</dt><dd><x-vehicle-name :value="$vehicle['name']" /></dd></div>
                    <div><dt>Ano e cor</dt><dd>{{ $vehicle['year'] }}, {{ $vehicle['color'] }}</dd></div>
                    <div><dt>Categoria</dt><dd>{{ $vehicle['category'] }}</dd></div>
                </dl>
            </section>

            <section>
                <h2>Período e valores</h2>
                <dl class="contract-facts">
                    <div><dt>Retirada</dt><dd class="mono">{{ $rental['starts_at'] }}</dd></div>
                    <div><dt>Devolução combinada</dt><dd class="mono">{{ $rental['ends_at'] }}</dd></div>
                    <div><dt>Valor previsto</dt><dd><x-money :cents="$rental['estimated_total_cents']" /></dd></div>
                    <div>
                        <dt>Diária</dt>
                        <dd>
                            @foreach ($rental['tiers'] as $days => $cents)
                                <span class="block"><x-money :cents="$cents" /> {{ $days === 1 ? 'a partir de 1 dia' : 'a partir de '.$days.' dias' }}</span>
                            @endforeach
                        </dd>
                    </div>
                    <div>
                        <dt>Quilometragem</dt>
                        <dd>
                            @if (is_null($rental['km_per_day']))
                                Livre
                            @else
                                {{ $rental['km_per_day'] }} km por diária; excedente <x-money :cents="$rental['extra_km_cents']" /> por km
                            @endif
                        </dd>
                    </div>
                    <div><dt>Combustível faltante</dt><dd><x-money :cents="$rental['fuel_eighth_cents']" /> por oitavo de tanque</dd></div>
                </dl>
            </section>

            @if (! is_null($inspection))
                <section>
                    <h2>Vistoria de retirada</h2>
                    <dl class="contract-facts">
                        <div><dt>Quilometragem (km)</dt><dd class="mono">{{ $inspection['odometer_km'] }}</dd></div>
                        <div><dt>Combustível</dt><dd class="mono">{{ $inspection['fuel_eighths'] }} de 8</dd></div>
                        @foreach ($inspection['checklist'] as $item)
                            <div><dt>{{ $item['label'] }}</dt><dd>{{ $item['present'] ? 'Conferido' : 'Não conferido' }}</dd></div>
                        @endforeach
                    </dl>
                    <p><strong>Observações:</strong> {{ $inspection['notes'] ?? 'nenhuma.' }}</p>

                    @if ($inspection['photos'] !== [])
                        <x-photo-grid>
                            @foreach ($inspection['photos'] as $photo)
                                <li>
                                    <figure>
                                        <img src="{{ $photo['url'] }}" alt="Foto {{ $loop->iteration }} da vistoria" />
                                        <figcaption>{{ $photo['caption'] ?? 'Foto '.$loop->iteration }}</figcaption>
                                    </figure>
                                </li>
                            @endforeach
                        </x-photo-grid>
                    @endif
                </section>
            @endif

            @include('rentals.contract-clauses')

            <div class="contract-signatures">
                <p>{{ $company['name'] }}</p>
                <p>{{ $customer['name'] }}</p>
            </div>
        </main>
    </body>
</html>
