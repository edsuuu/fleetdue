<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Component;

final class Sidebar extends Component
{
    /**
     * Área => itens: rota, texto, rotas que marcam o item como aberto e permissão exigida.
     */
    private const array AREAS = [
        'Balcão' => [
            ['today', 'Hoje', 'today', null],
            ['availability', 'Disponibilidade', 'availability', null],
            ['rentals.create', 'Nova reserva', 'rentals.create', null],
            ['rentals.index', 'Locações', 'rentals.*', null],
            ['customers.index', 'Clientes', 'customers.*', null],
        ],
        'Pátio' => [
            ['fleet.index', 'Frota', 'fleet.*', null],
            ['maintenances.index', 'Manutenções', 'maintenances.*', null],
            ['fines.index', 'Multas', 'fines.*', null],
        ],
        'Gerência' => [
            ['rates.index', 'Tarifas', 'rates.*', 'manage-rates'],
            ['users.index', 'Usuários', 'users.*', 'manage-users'],
        ],
    ];

    public function render(): View
    {
        return view('components.sidebar', ['areas' => $this->areas()]);
    }

    /**
     * Só entra no menu a tela que já tem rota e que a pessoa pode abrir.
     *
     * @return array<string, list<array{url: string, label: string, current: bool}>>
     */
    private function areas(): array
    {
        $areas = [];

        foreach (self::AREAS as $area => $items) {
            foreach ($items as [$route, $label, $pattern, $ability]) {
                if (! Route::has($route) || (! is_null($ability) && Gate::denies($ability))) {
                    continue;
                }

                $areas[$area][] = [
                    'url' => route($route),
                    'label' => $label,
                    // "Nova reserva" também casa com rentals.*, mas tem item próprio.
                    'current' => request()->routeIs($pattern) && ($route === 'rentals.create' || ! request()->routeIs('rentals.create')),
                ];
            }
        }

        return $areas;
    }
}
