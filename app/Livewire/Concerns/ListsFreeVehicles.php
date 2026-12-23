<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\Period;
use App\Domain\Plate;
use App\Models\Rental;
use App\Models\Vehicle;
use App\Services\VehicleSchedule;

trait ListsFreeVehicles
{
    /**
     * Carros que podem substituir o da reserva: livres no período inteiro, os da mesma categoria primeiro.
     *
     * @return list<array{id: int, label: string}>
     */
    private function freeVehicles(VehicleSchedule $schedule, Period $period, Rental $rental): array
    {
        $categoryId = (int) $rental->vehicle?->category_id;

        return array_values($schedule->available($period)
            ->whereKeyNot($rental->vehicle_id)
            ->with('category')
            ->orderBy('brand')
            ->orderBy('model')
            ->orderBy('id')
            ->get()
            ->sortByDesc(fn (Vehicle $vehicle): bool => (int) $vehicle->category_id === $categoryId)
            ->map(fn (Vehicle $vehicle): array => [
                'id' => (int) $vehicle->id,
                'label' => sprintf('%s %s, %s (%s)', $vehicle->brand, $vehicle->model, Plate::format($vehicle->plate), $vehicle->category?->name),
            ])
            ->all());
    }
}
