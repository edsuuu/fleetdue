<?php

declare(strict_types=1);

namespace App\Livewire\Rentals;

use App\Domain\Period;
use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Livewire\Concerns\ListsFreeVehicles;
use App\Models\Fine;
use App\Models\Inspection;
use App\Models\InspectionPhoto;
use App\Models\Rental;
use App\Models\RentalCharge;
use App\Models\Vehicle;
use App\Services\RentalService;
use App\Services\VehicleSchedule;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Show extends Component
{
    use ListsFreeVehicles;

    private const string INPUT_FORMAT = 'Y-m-d\TH:i';

    #[Locked]
    public int $rentalId;

    /** Período gravado na hora em que os campos foram preenchidos. */
    #[Locked]
    public string $loadedStart = '';

    #[Locked]
    public string $loadedEnd = '';

    public string $starts_at = '';

    public string $ends_at = '';

    public string $vehicle_id = '';

    public function mount(int $rentalId): void
    {
        $this->rentalId = $rentalId;
        $this->fillPeriod($this->rental());
    }

    public function reschedule(RentalService $rentals, VehicleSchedule $schedule): void
    {
        // Reserva que ficou para trás pode ganhar um novo fim sem mexer no início.
        $notBeforeToday = $this->starts_at === $this->loadedStart ? [] : ['after_or_equal:today'];

        $this->validate([
            'starts_at' => ['required', 'date_format:'.self::INPUT_FORMAT, ...$notBeforeToday],
            'ends_at' => ['required', 'date_format:'.self::INPUT_FORMAT, 'after:starts_at', 'after:now'],
        ], [
            'starts_at.after_or_equal' => 'O início não pode ser antes de hoje.',
            'ends_at.after' => 'O fim precisa ser depois do início e de agora.',
        ], [
            'starts_at' => 'início',
            'ends_at' => 'fim',
        ]);

        $period = new Period(new DateTimeImmutable($this->starts_at), new DateTimeImmutable($this->ends_at));

        $this->change(fn (): Rental => $schedule->write(function () use ($rentals, $period): Rental {
            $rental = $this->rental();

            // Conferido na mesma transação que grava: ficha velha não desfaz o que outra pessoa mudou.
            if ($rental->starts_at->format(self::INPUT_FORMAT) !== $this->loadedStart || $rental->ends_at->format(self::INPUT_FORMAT) !== $this->loadedEnd) {
                throw new OperationRefusedException('A reserva mudou depois que a ficha foi aberta. Nada foi gravado: confira o período atual e grave de novo.');
            }

            return $rentals->reschedule($rental, $period);
        }), 'ends_at', 'Período alterado.');
    }

    public function swap(RentalService $rentals): void
    {
        $this->validate(['vehicle_id' => ['required', 'integer', 'exists:vehicles,id']], [], ['vehicle_id' => 'veículo']);

        $vehicle = Vehicle::query()->findOrFail((int) $this->vehicle_id);

        $this->change(fn (): Rental => $rentals->swapVehicle($this->rental(), $vehicle), 'vehicle_id', 'Veículo trocado. O valor combinado não muda.');
    }

    public function cancel(RentalService $rentals): void
    {
        $this->change(fn (): Rental => $rentals->cancel($this->rental()), 'rental', 'Reserva cancelada. O período está livre.');
    }

    public function render(VehicleSchedule $schedule): View
    {
        $rental = $this->rental()->load(['customer', 'vehicle.category', 'creator', 'charges', 'inspections.photos', 'fines']);
        $reserved = $rental->status === RentalStatus::Reserved;
        $period = new Period($rental->starts_at, $rental->ends_at);

        return view('livewire.rentals.show', [
            'rental' => [
                'id' => $rental->id,
                'state' => $rental->isOverdue() ? 'late' : $rental->status->value,
                'status' => $rental->isOverdue() ? 'Atrasada' : $rental->status->label(),
                'customer' => (string) $rental->customer?->name,
                'customer_id' => $rental->customer_id,
                'vehicle' => sprintf('%s %s', $rental->vehicle?->brand, $rental->vehicle?->model),
                'category' => (string) $rental->vehicle?->category?->name,
                'plate' => (string) $rental->vehicle?->plate,
                'starts_at' => $rental->starts_at->format('d/m/Y H:i'),
                'ends_at' => $rental->ends_at->format('d/m/Y H:i'),
                'contracted_ends_at' => $rental->contracted_ends_at?->format('d/m/Y H:i'),
                'total_cents' => $rental->total_cents,
                'estimated_total_cents' => $rental->estimated_total_cents,
                'tiers' => $rental->rate_snapshot['tiers'],
                'km_per_day' => $rental->rate_snapshot['km_per_day'],
                'extra_km_cents' => $rental->rate_snapshot['extra_km_cents'],
                'creator' => (string) $rental->creator?->name,
            ],
            'reserved' => $reserved,
            'contract' => ! is_null($rental->contracted_ends_at),
            'options' => $reserved ? $this->freeVehicles($schedule, $period, $rental) : [],
            'open' => $rental->status === RentalStatus::Open,
            'closed' => $rental->status === RentalStatus::Closed,
            'charges' => $rental->charges->map(fn (RentalCharge $charge): array => $charge->only(['description', 'quantity', 'unit_cents', 'total_cents']))->all(),
            'inspections' => $rental->inspections->map($this->inspectionCard(...))->all(),
            'fines' => $rental->fines->map(fn (Fine $fine): array => [
                'id' => $fine->id,
                'notice_number' => $fine->notice_number,
                'description' => $fine->description,
                'infraction_at' => $fine->infraction_at->format('d/m/Y H:i'),
                'total_cents' => $fine->amount_cents + $fine->admin_fee_cents,
                'status' => $fine->status->label(),
            ])->all(),
        ]);
    }

    /**
     * @return array{title: string, odometer_km: int, fuel_eighths: int, checked: list<string>, notes: string|null, photos: list<array{url: string, caption: string|null}>}
     */
    private function inspectionCard(Inspection $inspection): array
    {
        return [
            'title' => sprintf('%s, %s', $inspection->kind->label(), $inspection->created_at->format('d/m/Y H:i')),
            'odometer_km' => $inspection->odometer_km,
            'fuel_eighths' => $inspection->fuel_eighths,
            'checked' => array_values(array_intersect_key(Inspection::CHECKLIST, array_filter($inspection->checklist))),
            'notes' => $inspection->notes,
            'photos' => array_values($inspection->photos->map(fn (InspectionPhoto $photo): array => [
                'url' => route('photos.show', $photo),
                'caption' => $photo->caption,
            ])->all()),
        ];
    }

    /**
     * Conflito de agenda fica junto do campo; recusa por estado vai para o alto, porque o formulário pode sumir.
     *
     * @param  Closure(): Rental  $action
     */
    private function change(Closure $action, string $conflictField, string $done): void
    {
        try {
            $action();
        } catch (VehicleUnavailableException $exception) {
            $this->refuse($conflictField, $exception->getMessage());

            return;
        } catch (OperationRefusedException $exception) {
            $this->fillPeriod($this->rental());
            $this->refuse('rental', $exception->getMessage());

            return;
        }

        $this->fillPeriod($this->rental());
        $this->reset('vehicle_id');
        $this->dispatch('toast', variant: 'success', text: $done);
        $this->dispatch('rental-changed');
    }

    private function refuse(string $field, string $message): void
    {
        Log::channel('operacao')->info('[INFO] mudança de locação recusada', [
            'rental_id' => $this->rentalId,
            'user_id' => Auth::id(),
            'message' => $message,
        ]);

        $this->addError($field, $message);
    }

    private function fillPeriod(Rental $rental): void
    {
        $this->starts_at = $rental->starts_at->format(self::INPUT_FORMAT);
        $this->loadedStart = $this->starts_at;
        $this->ends_at = $rental->ends_at->format(self::INPUT_FORMAT);
        $this->loadedEnd = $this->ends_at;
    }

    private function rental(): Rental
    {
        return Rental::query()->findOrFail($this->rentalId);
    }
}
