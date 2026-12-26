<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\FineStatus;
use App\Domain\Money;
use App\Domain\RentalStatus;
use App\Models\Fine;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;

/**
 * @phpstan-type BoardRow array{id: int, vehicle_id: int, plate: string, title: string, detail: string, note: string|null, url: string}
 * @phpstan-type BoardList array{label: string, title: string, empty: string, attention: bool, rows: list<BoardRow>}
 */
final class CounterBoard
{
    /**
     * As sete listas do balcão. A faixa do alto conta as linhas e o painel mostra as mesmas.
     *
     * @return array<string, BoardList>
     */
    public function lists(): array
    {
        $today = today();
        $tomorrow = $today->copy()->addDay();

        return [
            'pickups' => [
                'label' => 'Retiradas',
                'title' => 'Retiradas hoje',
                'empty' => 'Nenhuma retirada marcada para hoje.',
                'attention' => false,
                'rows' => $this->rentalRows(
                    Rental::query()->where('status', RentalStatus::Reserved)->where('starts_at', '>=', $today)->where('starts_at', '<', $tomorrow)->oldest('starts_at'),
                    fn (Rental $rental): string => sprintf('Sai às %s, volta %s', $rental->starts_at->format('H:i'), $rental->ends_at->format('d/m H:i')),
                    fn (Rental $rental): ?string => $rental->starts_at->lessThan(now()) ? 'horário já passou' : null,
                ),
            ],
            'returns' => [
                'label' => 'Devoluções',
                'title' => 'Devoluções hoje',
                'empty' => 'Nenhuma devolução prevista para o resto do dia.',
                'attention' => false,
                'rows' => $this->rentalRows(
                    Rental::query()->where('status', RentalStatus::Open)->where('ends_at', '>', now())->where('ends_at', '<', $tomorrow)->oldest('ends_at'),
                    fn (Rental $rental): string => sprintf('Volta às %s', $rental->ends_at->format('H:i')),
                ),
            ],
            'overdue' => [
                'label' => 'Atrasadas',
                'title' => 'Atrasadas',
                'empty' => 'Nenhum carro atrasado.',
                'attention' => true,
                'rows' => $this->rentalRows(
                    Rental::query()->where('status', RentalStatus::Open)->where('ends_at', '<=', now())->oldest('ends_at'),
                    fn (Rental $rental): string => sprintf('Era para voltar em %s', $rental->ends_at->format('d/m H:i')),
                ),
            ],
            'missed' => [
                'label' => 'Não retiradas',
                'title' => 'Não retiradas',
                'empty' => 'Nenhuma reserva ficou para trás.',
                'attention' => true,
                'rows' => $this->rentalRows(
                    Rental::query()->where('status', RentalStatus::Reserved)->where('starts_at', '<', $today)->oldest('starts_at'),
                    fn (Rental $rental): string => sprintf('A retirada era em %s', $rental->starts_at->format('d/m H:i')),
                ),
            ],
            'maintenance' => [
                'label' => 'Oficina',
                'title' => 'Em manutenção',
                'empty' => 'Nenhum carro na oficina.',
                'attention' => false,
                'rows' => $this->maintenanceRows(),
            ],
            'service' => [
                'label' => 'Revisões',
                'title' => 'Revisões vencidas',
                'empty' => 'Nenhuma revisão vencida.',
                'attention' => true,
                'rows' => $this->serviceRows(),
            ],
            'fines' => [
                'label' => 'Multas',
                'title' => 'Multas pendentes',
                'empty' => 'Nenhuma multa pendente.',
                'attention' => false,
                'rows' => $this->fineRows(),
            ],
        ];
    }

    /**
     * @param  Builder<Rental>  $query
     * @param  callable(Rental): string  $detail
     * @param  (callable(Rental): (string|null))|null  $note
     * @return list<BoardRow>
     */
    private function rentalRows(Builder $query, callable $detail, ?callable $note = null): array
    {
        return array_values($query->with(['customer', 'vehicle'])->get()->map(fn (Rental $rental): array => [
            'id' => $rental->id,
            'vehicle_id' => $rental->vehicle_id,
            'plate' => (string) $rental->vehicle?->plate,
            'title' => (string) $rental->customer?->name,
            'detail' => $detail($rental),
            'note' => is_null($note) ? null : $note($rental),
            'url' => route('rentals.show', $rental->id),
        ])->all());
    }

    /**
     * @return list<BoardRow>
     */
    private function maintenanceRows(): array
    {
        return array_values(Maintenance::query()->with('vehicle')->whereNull('completed_at')->where('starts_at', '<=', now())->oldest('ends_at')->get()
            ->map(fn (Maintenance $maintenance): array => [
                'id' => $maintenance->id,
                'vehicle_id' => $maintenance->vehicle_id,
                'plate' => (string) $maintenance->vehicle?->plate,
                'title' => $maintenance->kind,
                'detail' => sprintf('Fim previsto %s', $maintenance->ends_at->format('d/m H:i')),
                'note' => $maintenance->isOverdue() ? 'passou do fim previsto' : null,
                'url' => route('maintenances.index'),
            ])->all());
    }

    /**
     * @return list<BoardRow>
     */
    private function serviceRows(): array
    {
        return array_values(Vehicle::query()->serviceDue()->orderBy('brand')->orderBy('model')->get()
            ->map(fn (Vehicle $vehicle): array => [
                'id' => (int) $vehicle->id,
                'vehicle_id' => (int) $vehicle->id,
                'plate' => $vehicle->plate,
                'title' => sprintf('%s %s', $vehicle->brand, $vehicle->model),
                'detail' => sprintf('Está com %s km, revisão aos %s km', number_format($vehicle->odometer_km, 0, ',', '.'), number_format((int) $vehicle->next_service_km, 0, ',', '.')),
                'note' => null,
                'url' => route('fleet.index'),
            ])->all());
    }

    /**
     * @return list<BoardRow>
     */
    private function fineRows(): array
    {
        return array_values(Fine::query()->with(['vehicle', 'rental.customer'])->where('status', FineStatus::Pending)->oldest('due_on')->get()
            ->map(fn (Fine $fine): array => [
                'id' => $fine->id,
                'vehicle_id' => $fine->vehicle_id,
                'plate' => (string) $fine->vehicle?->plate,
                'title' => $fine->rental?->customer->name ?? 'Sem locação no momento',
                'detail' => sprintf('%s, vence %s', Money::format($fine->amount_cents + $fine->admin_fee_cents), $fine->due_on->format('d/m/Y')),
                'note' => $fine->due_on->lessThan(today()) ? 'vencida' : null,
                'url' => route('fines.index'),
            ])->all());
    }
}
