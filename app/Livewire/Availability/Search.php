<?php

declare(strict_types=1);

namespace App\Livewire\Availability;

use App\Domain\Period;
use App\Exceptions\OperationRefusedException;
use App\Models\Category;
use App\Models\Vehicle;
use App\Services\RentalService;
use App\Services\VehicleSchedule;
use DateTimeImmutable;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Search extends Component
{
    public string $starts_at = '';

    public string $ends_at = '';

    public string $category_id = '';

    /**
     * O que foi buscado. O resultado é recalculado dele, não dos campos que a pessoa continua editando.
     *
     * @var array{starts_at: string, ends_at: string, category_id: string}|null
     */
    #[Locked]
    public ?array $searched = null;

    public function search(): void
    {
        $this->searched = null;

        $this->validate([
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:today'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at', 'after:now'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ], [
            'starts_at.after_or_equal' => 'O início não pode ser antes de hoje.',
            'ends_at.after' => 'O fim precisa ser depois do início e de agora.',
        ], [
            'starts_at' => 'início',
            'ends_at' => 'fim',
            'category_id' => 'categoria',
        ]);

        $this->searched = ['starts_at' => $this->starts_at, 'ends_at' => $this->ends_at, 'category_id' => $this->category_id];
    }

    public function render(VehicleSchedule $schedule, RentalService $rentals): View
    {
        return view('livewire.availability.search', [
            'categories' => Category::query()->orderBy('name')->pluck('name', 'id'),
            'results' => $this->results($schedule, $rentals),
            'period' => is_null($this->searched) ? null : sprintf(
                'de %s a %s',
                new DateTimeImmutable($this->searched['starts_at'])->format('d/m/Y H:i'),
                new DateTimeImmutable($this->searched['ends_at'])->format('d/m/Y H:i'),
            ),
        ]);
    }

    /**
     * @return list<array{id: int, name: string, plate: string, category: string, estimate_cents: int|null, url: string|null}>|null
     */
    private function results(VehicleSchedule $schedule, RentalService $rentals): ?array
    {
        if (is_null($this->searched)) {
            return null;
        }

        ['starts_at' => $startsAt, 'ends_at' => $endsAt, 'category_id' => $categoryId] = $this->searched;

        $period = new Period(new DateTimeImmutable($startsAt), new DateTimeImmutable($endsAt));

        $vehicles = $schedule->available($period)
            ->when($categoryId !== '', fn ($query) => $query->where('category_id', (int) $categoryId))
            ->with('category')
            ->orderBy('brand')
            ->orderBy('model')
            ->orderBy('plate')
            ->get();

        $estimates = Category::query()->whereKey($vehicles->pluck('category_id')->unique()->all())->get()
            ->mapWithKeys(fn (Category $category): array => [(int) $category->id => $this->estimate($rentals, $category, $period)]);

        return array_values($vehicles->map(function (Vehicle $vehicle) use ($estimates, $startsAt, $endsAt): array {
            $estimate = $estimates->get($vehicle->category_id);

            return [
                'id' => (int) $vehicle->id,
                'name' => sprintf('%s %s', $vehicle->brand, $vehicle->model),
                'plate' => $vehicle->plate,
                'category' => (string) $vehicle->category?->name,
                'estimate_cents' => $estimate,
                'url' => is_null($estimate) ? null : route('rentals.create', ['veiculo' => $vehicle->id, 'inicio' => $startsAt, 'fim' => $endsAt]),
            ];
        })->all());
    }

    private function estimate(RentalService $rentals, Category $category, Period $period): ?int
    {
        try {
            return $rentals->estimate($category, $period);
        } catch (OperationRefusedException) {
            // O serviço já registrou no log; a tela mostra o carro sem valor.
            return null;
        }
    }
}
