<?php

declare(strict_types=1);

namespace App\Livewire\Availability;

use App\Domain\Period;
use App\Domain\Plate;
use App\Domain\RentalStatus;
use App\Livewire\Concerns\KeepsPageInRange;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\Vehicle;
use App\Services\VehicleSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @phpstan-type Bar array{key: string, state: string, status: string, what: string, who: string, from: int, to: int, starts_at: string, ends_at: string, description: string, url: string}
 */
final class Timeline extends Component
{
    use KeepsPageInRange;
    use WithPagination;

    #[Locked]
    public int $perPage = 20;

    /** @var list<int>|null nulo é a frota inteira */
    #[Reactive]
    public ?array $vehicleIds = null;

    #[Locked]
    public string $table = 'folded'; // 'folded', 'none' ou 'only'

    public function updatedVehicleIds(): void
    {
        $this->resetPage();
    }

    public function render(VehicleSchedule $schedule): View
    {
        $days = config()->integer('fleetdue.timeline_days');
        $start = CarbonImmutable::today();
        $window = new Period($start, $start->addDays($days));

        $fleet = $schedule->fleet($window)
            ->unless(is_null($this->vehicleIds), fn (Builder $query): Builder => $query->whereKey($this->vehicleIds))
            ->orderBy('brand')->orderBy('model')->orderBy('plate');

        $vehicles = $this->paginateInRange($fleet, $this->perPage);
        $occupations = $schedule->occupations($vehicles->getCollection()->modelKeys(), $window);

        return view('livewire.availability.timeline', [
            'rows' => $vehicles->through(fn (Vehicle $vehicle): array => [
                'vehicle_id' => (int) $vehicle->id,
                'name' => sprintf('%s %s', $vehicle->brand, $vehicle->model),
                'plate' => $vehicle->plate,
                'inactive' => ! $vehicle->active,
                'bars' => $occupations->get($vehicle->id)
                    ?->map(fn (Rental|Maintenance $occupation): array => $this->bar($occupation, $vehicle->plate, $start, $days * 24))
                    ->values()
                    ->all() ?? [],
            ]),
            'days' => $this->days($start, $days),
            'hours' => $days * 24,
            'now' => $this->hourOf(CarbonImmutable::now(), $start),
        ]);
    }

    /**
     * Posição em horas desde o começo da janela. A vencida vai até o fim: não se sabe quando acaba.
     *
     * @return Bar
     */
    private function bar(Rental|Maintenance $occupation, string $plate, CarbonImmutable $start, int $hours): array
    {
        [$state, $status] = $this->state($occupation);

        $from = max(0, $this->hourOf($occupation->starts_at, $start));
        $to = $occupation->isOverdue() ? $hours : min($hours, max($from + 1, $this->hourOf($occupation->ends_at, $start)));
        $isRental = $occupation instanceof Rental;
        $who = $isRental ? (string) $occupation->customer?->name : $occupation->kind;

        return [
            'key' => ($isRental ? 'rental-' : 'maintenance-').$occupation->id,
            'state' => $state,
            'status' => $status,
            'what' => sprintf('%s nº %d', $isRental ? 'locação' : 'manutenção', $occupation->id),
            'who' => $who,
            'from' => $from,
            'to' => $to,
            'starts_at' => $occupation->starts_at->format('d/m/Y H:i'),
            'ends_at' => $occupation->ends_at->format('d/m/Y H:i'),
            // Começa pelo texto que aparece na barra: é o que quem comanda por voz vai dizer.
            'description' => sprintf(
                '%s %s: %s nº %d, de %s a %s, %s',
                $status,
                $who,
                $isRental ? 'locação' : 'manutenção',
                $occupation->id,
                $occupation->starts_at->format('d/m H:i'),
                $occupation->ends_at->format('d/m H:i'),
                Plate::format($plate),
            ),
            'url' => $isRental ? route('rentals.show', $occupation->id) : route('maintenances.index'),
        ];
    }

    /**
     * @return array{string, string} classe de cor e texto do estado
     */
    private function state(Rental|Maintenance $occupation): array
    {
        if ($occupation instanceof Maintenance) {
            if ($occupation->isOverdue()) {
                return ['late', 'Oficina atrasada'];
            }

            return is_null($occupation->completed_at) ? ['maintenance', 'Manutenção'] : ['closed', 'Manutenção concluída'];
        }

        if ($occupation->isOverdue()) {
            return ['late', 'Atrasada'];
        }

        return [$occupation->status === RentalStatus::Closed ? 'closed' : $occupation->status->value, $occupation->status->label()];
    }

    private function hourOf(CarbonImmutable $moment, CarbonImmutable $start): int
    {
        return intdiv($moment->getTimestamp() - $start->getTimestamp(), 3600);
    }

    /**
     * @return list<array{date: string, number: string, weekday: string, today: bool, weekend: bool}>
     */
    private function days(CarbonImmutable $start, int $count): array
    {
        return array_map(function (int $offset) use ($start): array {
            $day = $start->addDays($offset);

            return [
                'date' => $day->format('Y-m-d'),
                'number' => $day->format('d'),
                'weekday' => $day->isoFormat('ddd'),
                'today' => $offset === 0,
                'weekend' => $day->isWeekend(),
            ];
        }, range(0, $count - 1));
    }
}
