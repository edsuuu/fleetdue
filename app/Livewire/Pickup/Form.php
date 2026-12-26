<?php

declare(strict_types=1);

namespace App\Livewire\Pickup;

use App\Domain\InspectionKind;
use App\Domain\Period;
use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Livewire\Concerns\FillsInspection;
use App\Livewire\Concerns\ListsFreeVehicles;
use App\Models\Customer;
use App\Models\Rental;
use App\Models\Vehicle;
use App\Services\InspectionService;
use App\Services\RentalService;
use App\Services\VehicleSchedule;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Form extends Component
{
    use FillsInspection;
    use ListsFreeVehicles;

    private const string INPUT_FORMAT = 'Y-m-d\TH:i';

    #[Locked]
    public int $rentalId;

    public string $ends_at = '';

    public string $vehicle_id = '';

    public function mount(int $rentalId): void
    {
        $this->rentalId = $rentalId;
        $this->rental();
    }

    public function swap(RentalService $rentals): void
    {
        $this->validate(['vehicle_id' => ['required', 'integer', 'exists:vehicles,id']], [], ['vehicle_id' => 'veículo']);

        try {
            $rentals->swapVehicle($this->rental(), Vehicle::query()->findOrFail((int) $this->vehicle_id));
        } catch (VehicleUnavailableException|OperationRefusedException $exception) {
            $this->refuse('vehicle_id', $exception->getMessage());

            return;
        }

        $this->reset('vehicle_id');
        $this->resetErrorBag();
        $this->dispatch('toast', variant: 'success', text: 'Veículo trocado. O valor combinado não muda.');
        $this->dispatch('rental-changed');
    }

    public function save(RentalService $rentals, InspectionService $inspections, VehicleSchedule $schedule): void
    {
        $this->resetErrorBag();

        $rental = $this->rental();

        if ($rental->status !== RentalStatus::Reserved) {
            $this->refuse('form', sprintf('Operação recusada: locação já %s.', $rental->status === RentalStatus::Cancelled ? 'cancelada' : 'retirada'));

            return;
        }

        $newEnd = $this->validateReading($rental);

        $check = function () use ($rentals, $schedule, $rental, $newEnd): void {
            $period = $rentals->pickUpPeriod($rental, $newEnd);
            $rentals->ensureLicensed($this->customer($rental), $period->end);
            $schedule->ensureFree($rental->vehicle_id, $period, $rental);
        };

        if (! $this->recordInspection($inspections, $rental, InspectionKind::Pickup, $check, fn (): Rental => $rentals->pickUp($rental, $newEnd))) {
            return;
        }

        session()->flash('status', 'Carro entregue. Imprima o contrato e colha a assinatura.');
        $this->redirectRoute('rentals.contract', ['rental' => $this->rentalId]);
    }

    public function render(RentalService $rentals, InspectionService $inspections, VehicleSchedule $schedule): View
    {
        $rental = $this->rental()->load(['customer', 'vehicle.category']);
        $reserved = $rental->status === RentalStatus::Reserved;

        return view('livewire.pickup.form', [
            'rental' => [
                'id' => $rental->id,
                'customer' => (string) $rental->customer?->name,
                'customer_id' => $rental->customer_id,
                'vehicle' => sprintf('%s %s', $rental->vehicle?->brand, $rental->vehicle?->model),
                'plate' => (string) $rental->vehicle?->plate,
                'starts_at' => $rental->starts_at->format('d/m/Y H:i'),
                'ends_at' => $rental->ends_at->format('d/m/Y H:i'),
                'odometer_km' => (int) $rental->vehicle?->odometer_km,
            ],
            'reserved' => $reserved,
            'contract' => ! is_null($rental->contracted_ends_at),
            ...$reserved ? $this->formData($rental, $rentals, $inspections, $schedule) : [],
        ]);
    }

    /**
     * O que impede a retirada aparece antes de alguém fotografar o carro.
     *
     * @return array<string, mixed>
     */
    private function formData(Rental $rental, RentalService $rentals, InspectionService $inspections, VehicleSchedule $schedule): array
    {
        $overdue = ! $rental->ends_at->isFuture();
        $newEnd = $this->parsedEnd();
        $end = $overdue ? max($newEnd ?? now()->addDay(), now()->addHour()) : $rental->ends_at;
        $license = null;
        $unavailable = null;
        $options = [];

        try {
            $rentals->ensureLicensed($this->customer($rental), $end);
        } catch (OperationRefusedException $exception) {
            $license = $exception->getMessage();
        }

        try {
            $schedule->ensureFree($rental->vehicle_id, new Period(now(), $end), $rental);
        } catch (VehicleUnavailableException $exception) {
            $unavailable = $exception->getMessage();
            // A troca confere o período da reserva; a retirada, de agora até o fim.
            $options = $this->freeVehicles($schedule, new Period(min($rental->starts_at, now()), $end), $rental);
        }

        return [
            'overdue' => $overdue,
            'license' => $license,
            'unavailable' => $unavailable,
            'options' => $options,
            ...$this->inspectionData($inspections),
        ];
    }

    /**
     * @return DateTimeImmutable|null o novo fim, quando o da reserva já passou
     */
    private function validateReading(Rental $rental): ?DateTimeImmutable
    {
        $overdue = ! $rental->ends_at->isFuture();
        $floor = (int) $rental->vehicle?->odometer_km;

        $this->validateInspection(
            $floor,
            sprintf('O carro está com %d km no cadastro. Confira o painel; se o cadastro estiver errado, corrija em Frota.', $floor),
            ['ends_at' => $overdue ? ['required', 'date_format:'.self::INPUT_FORMAT, 'after:now'] : ['nullable']],
            ['ends_at.required' => 'O fim previsto já passou: informe o novo fim.', 'ends_at.after' => 'O novo fim precisa ser depois de agora.'],
            ['ends_at' => 'novo fim'],
        );

        return $overdue ? $this->parsedEnd() : null;
    }

    private function parsedEnd(): ?DateTimeImmutable
    {
        return DateTimeImmutable::createFromFormat(self::INPUT_FORMAT, $this->ends_at) ?: null;
    }

    private function refuse(string $field, string $message): void
    {
        Log::channel('operacao')->info('[INFO] retirada recusada', [
            'rental_id' => $this->rentalId,
            'user_id' => Auth::id(),
            'message' => $message,
        ]);

        $this->addError($field, $message);
    }

    private function customer(Rental $rental): Customer
    {
        return Customer::query()->findOrFail($rental->customer_id);
    }

    private function rental(): Rental
    {
        return Rental::query()->findOrFail($this->rentalId);
    }
}
