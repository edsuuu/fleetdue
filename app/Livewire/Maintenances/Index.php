<?php

declare(strict_types=1);

namespace App\Livewire\Maintenances;

use App\Domain\Money;
use App\Domain\Period;
use App\Domain\Plate;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Livewire\Concerns\KeepsPageInRange;
use App\Models\Maintenance;
use App\Models\Vehicle;
use App\Rules\MoneyRule;
use App\Services\MaintenanceService;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use KeepsPageInRange;
    use WithPagination;

    /** Vazio mostra as abertas; "done", as concluídas. */
    public string $show = '';

    /** Quadro aberto: "schedule" (agendar ou remarcar), "complete" ou nenhum. */
    public string $dialog = '';

    #[Locked]
    public ?int $maintenanceId = null;

    public string $vehicle_id = '';

    public string $starts_at = '';

    public string $ends_at = '';

    public string $kind = '';

    public string $description = '';

    public string $cost = '';

    public string $odometer_km = '';

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->clearForm();
        $this->dialog = 'schedule';
    }

    public function edit(int $maintenanceId): void
    {
        $maintenance = Maintenance::query()->findOrFail($maintenanceId);

        $this->clearForm();
        $this->maintenanceId = $maintenance->id;
        $this->starts_at = $maintenance->starts_at->format('Y-m-d\TH:i');
        $this->ends_at = $maintenance->ends_at->format('Y-m-d\TH:i');
        $this->dialog = 'schedule';
    }

    public function save(MaintenanceService $maintenances): void
    {
        $this->kind = mb_trim($this->kind);
        $this->description = mb_trim($this->description);

        $rules = [
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at', 'after:now'],
        ];

        if (is_null($this->maintenanceId)) {
            $rules += [
                'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
                'kind' => ['required', 'string', 'max:60'],
                'description' => ['nullable', 'string', 'max:500'],
            ];
        }

        /** @var array{starts_at: string, ends_at: string, vehicle_id?: string, kind?: string, description?: string} $input */
        $input = $this->validate($rules, [
            'ends_at.after' => 'O fim precisa ser depois do início e de agora.',
        ], [
            'vehicle_id' => 'veículo',
            'starts_at' => 'início',
            'ends_at' => 'fim',
            'kind' => 'tipo',
            'description' => 'descrição',
        ]);

        $period = new Period(new DateTimeImmutable($input['starts_at']), new DateTimeImmutable($input['ends_at']));

        try {
            if (is_null($this->maintenanceId)) {
                $maintenances->schedule(
                    Vehicle::query()->findOrFail((int) $this->vehicle_id),
                    $period,
                    $this->kind,
                    $this->description === '' ? null : $this->description,
                );
            } else {
                $maintenances->reschedule(Maintenance::query()->findOrFail($this->maintenanceId), $period);
            }
        } catch (OperationRefusedException|VehicleUnavailableException $exception) {
            $this->logRefusal($exception->getMessage());
            $this->addError('ends_at', $exception->getMessage());

            return;
        }

        $this->dialog = '';
        $this->dispatch('toast', variant: 'success', text: is_null($this->maintenanceId) ? 'Manutenção agendada.' : 'Manutenção remarcada.');
    }

    public function finish(int $maintenanceId, MaintenanceService $maintenances): void
    {
        $maintenance = Maintenance::query()->with('vehicle')->findOrFail($maintenanceId);

        try {
            $maintenances->ensureStarted($maintenance);
        } catch (OperationRefusedException $exception) {
            $this->logRefusal($exception->getMessage());
            $this->dispatch('toast', variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->clearForm();
        $this->maintenanceId = $maintenance->id;
        $this->odometer_km = (string) $maintenance->vehicle?->odometer_km;
        $this->dialog = 'complete';
    }

    public function complete(MaintenanceService $maintenances): void
    {
        /** @var array{cost: string, odometer_km: string} $input */
        $input = $this->validate([
            'cost' => ['bail', 'required', new MoneyRule],
            'odometer_km' => ['required', 'integer', 'between:0,9999999'],
        ], [], [
            'cost' => 'custo',
            'odometer_km' => 'quilometragem',
        ]);

        try {
            $maintenances->complete(
                Maintenance::query()->findOrFail($this->maintenanceId),
                Money::parse($input['cost']),
                (int) $input['odometer_km'],
            );
        } catch (OperationRefusedException|VehicleUnavailableException $exception) {
            $this->logRefusal($exception->getMessage());
            $this->addError('odometer_km', $exception->getMessage());

            return;
        }

        $this->dialog = '';
        $this->dispatch('toast', variant: 'success', text: 'Manutenção concluída.');
    }

    public function cancel(int $maintenanceId, MaintenanceService $maintenances): void
    {
        try {
            $maintenances->cancel(Maintenance::query()->findOrFail($maintenanceId));
        } catch (OperationRefusedException|VehicleUnavailableException $exception) {
            $this->logRefusal($exception->getMessage());
            $this->dispatch('toast', variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->dispatch('toast', variant: 'success', text: 'Manutenção cancelada. O período ficou livre.');
    }

    public function dismiss(): void
    {
        $this->dialog = '';
    }

    public function render(): View
    {
        $done = $this->show === 'done';

        $query = Maintenance::query()
            ->with('vehicle')
            ->when($done, fn ($query) => $query->whereNotNull('completed_at')->latest('completed_at'))
            ->when(! $done, fn ($query) => $query->whereNull('completed_at')->oldest('starts_at'))
            ->orderBy('id');

        $maintenances = $this->paginateInRange($query)
            ->through(function (Maintenance $maintenance): array {
                [$state, $label] = match (true) {
                    ! is_null($maintenance->completed_at) => ['closed', 'Concluída'],
                    $maintenance->isOverdue() => ['late', 'Atrasada'],
                    $maintenance->starts_at->isPast() => ['maintenance', 'Em andamento'],
                    default => ['reserved', 'Agendada'],
                };

                return [
                    'id' => $maintenance->id,
                    'plate' => (string) $maintenance->vehicle?->plate,
                    'vehicle' => sprintf('%s %s', $maintenance->vehicle?->brand, $maintenance->vehicle?->model),
                    'kind' => $maintenance->kind,
                    'description' => $maintenance->description,
                    'starts_at' => $maintenance->starts_at->format('d/m/Y H:i'),
                    'ends_at' => $maintenance->ends_at->format('d/m/Y H:i'),
                    'state' => $state,
                    'status' => $label,
                    'cost_cents' => $maintenance->cost_cents,
                ];
            });

        return view('livewire.maintenances.index', [
            'maintenances' => $maintenances,
            'serviceDue' => Vehicle::query()->serviceDue()->orderBy('plate')->get()
                ->map(fn (Vehicle $vehicle): array => [
                    'id' => $vehicle->id,
                    'plate' => $vehicle->plate,
                    'name' => sprintf('%s %s', $vehicle->brand, $vehicle->model),
                    'odometer' => number_format($vehicle->odometer_km, 0, ',', '.'),
                    'next_service' => number_format((int) $vehicle->next_service_km, 0, ',', '.'),
                ]),
            'vehicles' => $this->vehicleOptions(),
            'subject' => $this->subject(),
        ]);
    }

    private function clearForm(): void
    {
        $this->reset('maintenanceId', 'vehicle_id', 'starts_at', 'ends_at', 'kind', 'description', 'cost', 'odometer_km');
        $this->resetValidation();
    }

    private function logRefusal(string $message): void
    {
        Log::channel('operacao')->info('[INFO] manutenção recusada', [
            'maintenance_id' => $this->maintenanceId,
            'user_id' => Auth::id(),
            'message' => $message,
        ]);
    }

    /**
     * Só monta a lista quando o quadro de agendar está aberto.
     *
     * @return array<int, string>
     */
    private function vehicleOptions(): array
    {
        if ($this->dialog !== 'schedule' || ! is_null($this->maintenanceId)) {
            return [];
        }

        return Vehicle::query()->orderBy('brand')->orderBy('model')->orderBy('plate')->get()
            ->mapWithKeys(fn (Vehicle $vehicle): array => [
                $vehicle->id => sprintf('%s %s, %s', $vehicle->brand, $vehicle->model, Plate::format($vehicle->plate)),
            ])
            ->all();
    }

    /**
     * Qual manutenção está sendo remarcada ou concluída.
     */
    private function subject(): ?string
    {
        if (is_null($this->maintenanceId)) {
            return null;
        }

        $maintenance = Maintenance::query()->with('vehicle')->find($this->maintenanceId);

        if (is_null($maintenance)) {
            return null;
        }

        return sprintf('%s, %s %s (%s)', $maintenance->kind, $maintenance->vehicle?->brand, $maintenance->vehicle?->model, Plate::format((string) $maintenance->vehicle?->plate));
    }
}
