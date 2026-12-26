<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Services\CounterBoard;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Component;

final class Counter extends Component
{
    /**
     * Rota, texto, rotas que marcam o item como aberto e permissão exigida.
     */
    private const array RECORDS = [
        ['customers.index', 'Clientes', 'customers.*', null],
        ['rates.index', 'Tarifas', 'rates.*', 'manage-rates'],
        ['users.index', 'Usuários', 'users.*', 'manage-users'],
    ];

    public function __construct(private readonly CounterBoard $board) {}

    public function render(): View
    {
        // ponytail: a faixa lê as listas inteiras só para contar. Se a tela ficar lenta, trocar por count() no banco.
        $counters = $this->counters();

        return view('components.counter', [
            'counters' => $counters,
            'alerts' => array_sum(array_column(array_filter($counters, fn (array $counter): bool => $counter['attention']), 'count')),
            'records' => $this->records(),
            'inside' => ! request()->routeIs('today'),
        ]);
    }

    /**
     * @return list<array{url: string, label: string, count: int, attention: bool, current: bool}>
     */
    private function counters(): array
    {
        $counters = [];

        foreach ($this->board->lists() as $key => $list) {
            $count = count($list['rows']);

            $counters[] = [
                'url' => route('today', ['lista' => $key]),
                'label' => $list['label'],
                'count' => $count,
                'attention' => $list['attention'] && $count > 0,
                'current' => request()->routeIs('today') && request()->query('lista') === $key,
            ];
        }

        return $counters;
    }

    /**
     * Só entra no menu a tela que já tem rota e que a pessoa pode abrir.
     *
     * @return list<array{url: string, label: string, current: bool}>
     */
    private function records(): array
    {
        $records = [];

        foreach (self::RECORDS as [$route, $label, $pattern, $ability]) {
            if (! Route::has($route) || (! is_null($ability) && Gate::denies($ability))) {
                continue;
            }

            $records[] = ['url' => route($route), 'label' => $label, 'current' => request()->routeIs($pattern)];
        }

        return $records;
    }
}
