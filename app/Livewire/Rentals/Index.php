<?php

declare(strict_types=1);

namespace App\Livewire\Rentals;

use App\Models\Rental;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use WithPagination;

    public function render(): View
    {
        $rentals = Rental::query()
            ->with(['customer', 'vehicle'])
            ->latest('starts_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->through(fn (Rental $rental): array => [
                'id' => $rental->id,
                'customer' => $rental->customer?->name,
                'vehicle' => sprintf('%s %s', $rental->vehicle?->brand, $rental->vehicle?->model),
                'plate' => (string) $rental->vehicle?->plate,
                'starts_at' => $rental->starts_at->format('d/m/Y H:i'),
                'ends_at' => $rental->ends_at->format('d/m/Y H:i'),
                'state' => $rental->isOverdue() ? 'late' : $rental->status->value,
                'status' => $rental->isOverdue() ? 'Atrasada' : $rental->status->label(),
                'estimated_total_cents' => $rental->estimated_total_cents,
            ]);

        return view('livewire.rentals.index', ['rentals' => $rentals]);
    }
}
