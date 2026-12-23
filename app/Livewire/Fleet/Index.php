<?php

declare(strict_types=1);

namespace App\Livewire\Fleet;

use App\Domain\Plate;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Livewire\Concerns\KeepsPageInRange;
use App\Models\Category;
use App\Models\Vehicle;
use App\Services\VehicleSchedule;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use KeepsPageInRange;
    use WithPagination;

    public string $search = '';

    public bool $showForm = false;

    #[Locked]
    public ?int $vehicleId = null;

    /** @var array<string, mixed> */
    #[Locked]
    public array $opened = [];

    public string $category_id = '';

    public string $plate = '';

    public string $brand = '';

    public string $model = '';

    public string $year = '';

    public string $color = '';

    public string $odometer_km = '';

    public string $next_service_km = '';

    public bool $active = true;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->clearForm();
        $this->showForm = true;
    }

    public function edit(int $vehicleId): void
    {
        $vehicle = Vehicle::query()->findOrFail($vehicleId);

        $this->clearForm();
        $this->vehicleId = $vehicle->id;
        $this->category_id = (string) $vehicle->category_id;
        $this->plate = Plate::format($vehicle->plate);
        $this->brand = $vehicle->brand;
        $this->model = $vehicle->model;
        $this->year = (string) $vehicle->year;
        $this->color = $vehicle->color;
        $this->odometer_km = (string) $vehicle->odometer_km;
        $this->next_service_km = (string) $vehicle->next_service_km;
        $this->active = $vehicle->active;
        $this->opened = $vehicle->only($vehicle->getFillable());
        $this->showForm = true;
    }

    public function save(VehicleSchedule $schedule): void
    {
        $this->plate = mb_strtoupper(str_replace(['-', ' '], '', mb_trim($this->plate)));
        $this->brand = mb_trim($this->brand);
        $this->model = mb_trim($this->model);
        $this->color = mb_trim($this->color);

        /** @var array{category_id: string, plate: string, brand: string, model: string, year: string, color: string, odometer_km: string, next_service_km: string} $input */
        $input = $this->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'plate' => ['bail', 'required', $this->validPlate(...), Rule::unique('vehicles', 'plate')->ignore($this->vehicleId)],
            'brand' => ['required', 'string', 'max:60'],
            'model' => ['required', 'string', 'max:60'],
            'year' => ['required', 'integer', sprintf('between:1950,%d', now()->year + 1)],
            'color' => ['required', 'string', 'max:30'],
            'odometer_km' => ['required', 'integer', 'between:0,9999999'],
            'next_service_km' => ['nullable', 'integer', 'between:1,9999999'],
        ], [
            'plate.unique' => 'Já existe um veículo com essa placa.',
        ], [
            'category_id' => 'categoria',
            'plate' => 'placa',
            'brand' => 'marca',
            'model' => 'modelo',
            'year' => 'ano',
            'color' => 'cor',
            'odometer_km' => 'quilometragem',
            'next_service_km' => 'próxima revisão',
        ]);

        $attributes = [
            ...$input,
            'next_service_km' => $input['next_service_km'] === '' ? null : (int) $input['next_service_km'],
            'active' => is_null($this->vehicleId) || $this->active,
        ];

        try {
            $vehicle = $schedule->write(function () use ($schedule, $attributes): Vehicle {
                $vehicle = is_null($this->vehicleId) ? new Vehicle : Vehicle::query()->findOrFail($this->vehicleId);

                // O quadro regrava todos os campos: se o carro mudou depois de aberto, o valor antigo apagaria o novo.
                if ($vehicle->exists && $vehicle->only($vehicle->getFillable()) !== $this->opened) {
                    throw new OperationRefusedException('O veículo mudou enquanto o quadro estava aberto. Nada foi gravado: volte e abra de novo.');
                }

                if ($vehicle->exists && $vehicle->active && ! $attributes['active']) {
                    $schedule->ensureNoRentalAhead($vehicle->id);
                }

                $vehicle->fill($attributes)->save();

                return $vehicle;
            });
        } catch (OperationRefusedException|VehicleUnavailableException $exception) {
            Log::channel('operacao')->info('[INFO] veículo não gravado', [
                'vehicle_id' => $this->vehicleId,
                'user_id' => Auth::id(),
                'message' => $exception->getMessage(),
            ]);

            $this->addError('active', $exception->getMessage());

            return;
        }

        Log::channel('operacao')->info('[INFO] veículo gravado', [
            'vehicle_id' => $vehicle->id,
            'active' => $vehicle->active,
            'user_id' => Auth::id(),
        ]);

        $this->showForm = false;
        $this->dispatch('toast', variant: 'success', text: sprintf('Veículo %s gravado.', Plate::format($vehicle->plate)));
    }

    public function dismiss(): void
    {
        $this->showForm = false;
    }

    public function render(): View
    {
        $term = mb_trim($this->search);

        $query = Vehicle::query()
            ->with('category')
            ->when($term !== '', fn (Builder $query): Builder => $query->where(fn (Builder $match): Builder => $match
                ->whereLike('plate', '%'.str_replace(['-', ' '], '', $term).'%')
                ->orWhereLike('brand', '%'.$term.'%')
                ->orWhereLike('model', '%'.$term.'%')))
            ->orderByDesc('active')
            ->orderBy('brand')
            ->orderBy('model')
            ->orderBy('plate');

        $vehicles = $this->paginateInRange($query)
            ->through(fn (Vehicle $vehicle): array => [
                'id' => $vehicle->id,
                'plate' => $vehicle->plate,
                'name' => sprintf('%s %s', $vehicle->brand, $vehicle->model),
                'detail' => sprintf('%d, %s', $vehicle->year, $vehicle->color),
                'category' => $vehicle->category?->name,
                'odometer' => number_format($vehicle->odometer_km, 0, ',', '.'),
                'next_service' => is_null($vehicle->next_service_km) ? '—' : number_format($vehicle->next_service_km, 0, ',', '.'),
                'service_due' => $vehicle->isServiceDue(),
                'active' => $vehicle->active,
            ]);

        return view('livewire.fleet.index', [
            'vehicles' => $vehicles,
            'categories' => Category::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    private function clearForm(): void
    {
        $this->reset('vehicleId', 'opened', 'category_id', 'plate', 'brand', 'model', 'year', 'color', 'odometer_km', 'next_service_km', 'active');
        $this->resetValidation();
    }

    private function validPlate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            Plate::normalize(is_string($value) ? $value : '');
        } catch (InvalidArgumentException $exception) {
            $fail($exception->getMessage());
        }
    }
}
