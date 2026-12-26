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
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @phpstan-type Bar array{key: string, state: string, status: string, what: string, who: string, from: int, to: int, starts_at: string, ends_at: string, description: string, url: string, due: int|null, current: bool}
 */
#[On('rental-changed')]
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

    /** Com uma locação, a linha do tempo vira a faixa do carro dela, com a barra marcada. */
    #[Locked]
    public ?int $rentalId = null;

    public function updatedVehicleIds(): void
    {
        $this->resetPage();
    }

    public function render(VehicleSchedule $schedule): View
    {
        $days = config()->integer('fleetdue.timeline_days');
        $rental = is_null($this->rentalId) ? null : Rental::query()->find($this->rentalId);
        $start = $this->firstDay($rental, $days);
        $window = new Period($start, $start->addDays($days));

        // Lido da locação a cada desenho: trocar o carro na ficha troca a faixa.
        $vehicleIds = is_null($this->rentalId) ? $this->vehicleIds : [$rental?->vehicle_id];
        $now = $this->hourOf(CarbonImmutable::now(), $start);

        $fleet = $schedule->fleet($window)
            ->unless(is_null($vehicleIds), fn (Builder $query): Builder => $query->whereKey($vehicleIds))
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
            'now' => $now >= 0 && $now < $days * 24 ? $now : null,
        ]);
    }

    /**
     * A janela começa hoje. A da faixa começa no dia da locação, quando ela já acabou ou ainda está longe.
     */
    private function firstDay(?Rental $rental, int $days): CarbonImmutable
    {
        $today = CarbonImmutable::today();

        if (is_null($rental) || $rental->isOverdue()) {
            return $today;
        }

        $visible = $rental->ends_at->greaterThan($today) && $rental->starts_at->lessThan($today->addDays($days));

        return $visible ? $today : $rental->starts_at->startOfDay();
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
            'due' => $isRental ? $this->dueHour($occupation, $start) : null,
            'current' => $isRental && $occupation->id === $this->rentalId,
        ];
    }

    /**
     * Hora cheia em que o balcão tem de agir: o carro na rua volta, o reservado sai. A régua compara com ela.
     */
    private function dueHour(Rental $rental, CarbonImmutable $start): ?int
    {
        $moment = match (true) {
            $rental->isOverdue() => null,
            $rental->status === RentalStatus::Open => $rental->ends_at,
            $rental->status === RentalStatus::Reserved => $rental->starts_at,
            default => null,
        };

        // Arredonda para cima: o que vence às 10:45 ainda não venceu às 10:00.
        return is_null($moment) ? null : (int) ceil(($moment->getTimestamp() - $start->getTimestamp()) / 3600);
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
     * @return list<array{date: string, short: string, number: string, weekday: string, today: bool, weekend: bool}>
     */
    private function days(CarbonImmutable $start, int $count): array
    {
        return array_map(function (int $offset) use ($start): array {
            $day = $start->addDays($offset);

            return [
                'date' => $day->format('Y-m-d'),
                'short' => $day->isoFormat('ddd DD/MM'),
                'number' => $day->format('d'),
                'weekday' => $day->isoFormat('ddd'),
                'today' => $day->isToday(),
                'weekend' => $day->isWeekend(),
            ];
        }, range(0, $count - 1));
    }
}
