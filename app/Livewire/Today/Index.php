<?php

declare(strict_types=1);

namespace App\Livewire\Today;

use App\Models\Vehicle;
use App\Services\CounterBoard;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * @phpstan-import-type BoardList from CounterBoard
 */
final class Index extends Component
{
    #[Url(as: 'lista')]
    public string $list = '';

    #[Url(as: 'carro')]
    public ?int $vehicleId = null;

    public function render(CounterBoard $board): View
    {
        $lists = $board->lists();
        $vehicle = is_null($this->vehicleId) ? null : Vehicle::query()->find($this->vehicleId);
        $chosen = is_null($vehicle) ? $lists[$this->list] ?? null : null;

        return view('livewire.today.index', [
            'date' => Str::ucfirst(today()->isoFormat('dddd, D [de] MMMM')),
            'vehicle' => $vehicle,
            'chosen' => $chosen,
            'vehicleIds' => $this->vehicleIds($vehicle, $chosen),
            'lists' => is_null($chosen) ? $this->alerts($lists) : [$this->list => $chosen],
        ]);
    }

    /**
     * Carros que ficam na linha do tempo. Nulo é a frota inteira.
     *
     * @param  BoardList|null  $chosen
     * @return list<int>|null
     */
    private function vehicleIds(?Vehicle $vehicle, ?array $chosen): ?array
    {
        if (! is_null($vehicle)) {
            return [(int) $vehicle->id];
        }

        return is_null($chosen) ? null : array_values(array_unique(array_column($chosen['rows'], 'vehicle_id')));
    }

    /**
     * Sem contador escolhido, aparece o que pede atenção. Num dia sem alerta, as retiradas.
     *
     * @param  array<string, BoardList>  $lists
     * @return array<string, BoardList>
     */
    private function alerts(array $lists): array
    {
        $alerts = array_filter($lists, fn (array $list): bool => $list['attention'] && $list['rows'] !== []);

        return $alerts === [] ? ['pickups' => $lists['pickups']] : $alerts;
    }
}
