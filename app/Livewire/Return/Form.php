<?php

declare(strict_types=1);

namespace App\Livewire\Return;

use App\Domain\InspectionKind;
use App\Domain\Money;
use App\Domain\Period;
use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Livewire\Concerns\FillsInspection;
use App\Livewire\Concerns\ListsFreeVehicles;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Rules\MoneyRule;
use App\Services\InspectionService;
use App\Services\RentalService;
use App\Services\VehicleSchedule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * @phpstan-type Reached array{key: string, name: string, starts_at: string, ends_at: string, detail: string, url: string, options: array<string, string>}
 */
final class Form extends Component
{
    use FillsInspection;
    use ListsFreeVehicles;

    private const int MAX_DAMAGES = 20;

    #[Locked]
    public int $rentalId;

    /** @var list<array{description: string, amount: string}> */
    public array $damages = [];

    /** @var array<string, string> escolha por ocupação alcançada: "cancel", "postpone" ou "swap-ID do veículo" */
    public array $decisions = [];

    public function mount(int $rentalId): void
    {
        $this->rentalId = $rentalId;
        $this->rental();
    }

    public function addDamage(): void
    {
        if (count($this->damages) >= self::MAX_DAMAGES) {
            return;
        }

        $this->damages = [...$this->damages, ['description' => '', 'amount' => '']];
    }

    public function removeDamage(int $index): void
    {
        $this->damages = array_values(array_diff_key($this->damages, [$index => true]));
        $this->resetErrorBag();
    }

    public function save(RentalService $rentals, InspectionService $inspections, VehicleSchedule $schedule): void
    {
        $this->resetErrorBag();

        $rental = $this->rental();

        if ($rental->status !== RentalStatus::Open) {
            $this->refuse('form', 'Operação recusada: esta locação não está na rua.');

            return;
        }

        try {
            $reached = $this->reached($schedule, $rental, $rentals->returnPeriod($rental));
        } catch (OperationRefusedException $exception) {
            $this->refuse('form', $exception->getMessage());

            return;
        }

        $this->validateReturn($rental, $reached);

        $odometerKm = (int) $this->odometer_km;
        $fuelEighths = (int) $this->fuel_eighths;
        $damages = $this->pricedDamages();
        $decisions = $this->chosenDecisions($reached);

        $saved = $this->recordInspection(
            $inspections,
            $rental,
            InspectionKind::Return,
            fn (): array => $rentals->closingPrice($rental, $rentals->returnPeriod($rental), $odometerKm, $fuelEighths, $damages),
            fn (): Rental => $rentals->close($rental, $odometerKm, $fuelEighths, $damages, $decisions),
        );

        if (! $saved) {
            return;
        }

        session()->flash('status', 'Carro devolvido. O veículo está livre e o valor devido está abaixo.');
        $this->redirectRoute('rentals.show', ['rental' => $this->rentalId], navigate: true);
    }

    public function render(RentalService $rentals, InspectionService $inspections, VehicleSchedule $schedule): View
    {
        $rental = $this->rental()->load(['customer', 'vehicle']);
        $open = $rental->status === RentalStatus::Open;

        return view('livewire.return.form', [
            'rental' => [
                'id' => $rental->id,
                'customer' => (string) $rental->customer?->name,
                'customer_id' => $rental->customer_id,
                'vehicle' => sprintf('%s %s', $rental->vehicle?->brand, $rental->vehicle?->model),
                'plate' => (string) $rental->vehicle?->plate,
                'starts_at' => $rental->starts_at->format('d/m/Y H:i'),
                'ends_at' => ($rental->contracted_ends_at ?? $rental->ends_at)->format('d/m/Y H:i'),
                'late' => $rental->isOverdue(),
            ],
            'open' => $open,
            ...$open ? $this->formData($rental, $rentals, $inspections, $schedule) : [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Rental $rental, RentalService $rentals, InspectionService $inspections, VehicleSchedule $schedule): array
    {
        $period = null;
        $tooSoon = null;

        try {
            $period = $rentals->returnPeriod($rental);
        } catch (OperationRefusedException $exception) {
            $tooSoon = $exception->getMessage();
        }

        $pickup = $this->pickup($rental);

        return [
            'tooSoon' => $tooSoon,
            'pickup' => is_null($pickup) ? null : [
                'odometer_km' => $pickup->odometer_km,
                'fuel_eighths' => $pickup->fuel_eighths,
                'notes' => $pickup->notes,
                'missing' => array_values(array_diff_key(Inspection::CHECKLIST, array_filter($pickup->checklist))),
            ],
            'reached' => is_null($period) ? [] : $this->reached($schedule, $rental, $period),
            'price' => is_null($period) ? null : $this->preview($rentals, $rental, $period),
            'canAddDamage' => count($this->damages) < self::MAX_DAMAGES,
            ...$this->inspectionData($inspections),
        ];
    }

    /**
     * Cada ocupação que o atraso alcançou, com as saídas possíveis agora.
     *
     * @return list<Reached>
     */
    private function reached(VehicleSchedule $schedule, Rental $rental, Period $period): array
    {
        return array_values($schedule->reachedBy($rental, $period)
            ->map(fn (Rental|Maintenance $occupation): array => [
                'starts_at' => $occupation->starts_at->format('d/m/Y H:i'),
                'ends_at' => $occupation->ends_at->format('d/m/Y H:i'),
                ...$occupation instanceof Rental ? $this->reachedReservation($schedule, $occupation) : $this->reachedMaintenance($occupation),
            ])
            ->all());
    }

    /**
     * @return array{key: string, name: string, detail: string, url: string, options: array<string, string>}
     */
    private function reachedReservation(VehicleSchedule $schedule, Rental $reservation): array
    {
        $options = [];

        foreach ($this->freeVehicles($schedule, new Period($reservation->starts_at, $reservation->ends_at), $reservation) as $vehicle) {
            $options['swap-'.$vehicle['id']] = 'Trocar para '.$vehicle['label'];
        }

        return [
            'key' => 'rental-'.$reservation->id,
            'name' => sprintf('Reserva nº %d', $reservation->id),
            'detail' => (string) $reservation->customer?->name,
            'url' => route('rentals.show', $reservation->id),
            'options' => [...$options, 'cancel' => 'Cancelar a reserva'],
        ];
    }

    /**
     * @return array{key: string, name: string, detail: string, url: string, options: array<string, string>}
     */
    private function reachedMaintenance(Maintenance $maintenance): array
    {
        return [
            'key' => 'maintenance-'.$maintenance->id,
            'name' => sprintf('Manutenção nº %d', $maintenance->id),
            'detail' => $maintenance->kind,
            'url' => route('maintenances.index'),
            'options' => ['postpone' => 'Adiar para a devolução, com a mesma duração', 'cancel' => 'Cancelar a manutenção'],
        ];
    }

    /**
     * @param  list<Reached>  $reached
     */
    private function validateReturn(Rental $rental, array $reached): void
    {
        $floor = (int) $this->pickup($rental)?->odometer_km;
        $rules = [];
        $messages = [];

        foreach ($reached as $occupation) {
            $field = 'decisions.'.$occupation['key'];
            $rules[$field] = ['required', Rule::in(array_keys($occupation['options']))];
            $messages[$field.'.required'] = sprintf('Escolha o que fazer com a %s.', Str::lcfirst($occupation['name']));
            $messages[$field.'.in'] = 'Essa opção não está mais disponível. Escolha outra.';
        }

        $this->validateInspection(
            $floor,
            sprintf('O carro saiu com %d km. Confira o painel.', $floor),
            [
                ...$rules,
                'damages' => ['array', 'max:'.self::MAX_DAMAGES],
                'damages.*.description' => ['required', 'string', 'max:120'],
                'damages.*.amount' => ['bail', 'required', new MoneyRule(1)],
            ],
            $messages,
            ['damages.*.description' => 'descrição da avaria', 'damages.*.amount' => 'valor da avaria'],
        );
    }

    /**
     * @param  list<Reached>  $reached
     * @return array{rentals: array<int, int|null>, maintenances: array<int, bool>}
     */
    private function chosenDecisions(array $reached): array
    {
        $decisions = ['rentals' => [], 'maintenances' => []];

        foreach ($reached as ['key' => $key]) {
            $choice = $this->decisions[$key];
            $id = (int) Str::after($key, '-');

            if (str_starts_with($key, 'maintenance-')) {
                $decisions['maintenances'][$id] = $choice === 'postpone';
            } else {
                $decisions['rentals'][$id] = $choice === 'cancel' ? null : (int) Str::after($choice, 'swap-');
            }
        }

        return $decisions;
    }

    /**
     * O valor se o carro for recebido agora. Só aparece quando dá para calcular; quem vale é o do fechamento.
     *
     * @return array{lines: list<array{kind: string, description: string, quantity: int, unit_cents: int, total_cents: int}>, total_cents: int}|null
     */
    private function preview(RentalService $rentals, Rental $rental, Period $period): ?array
    {
        if (preg_match('/^\d{1,7}$/D', $this->odometer_km) !== 1 || preg_match('/^[0-8]$/D', $this->fuel_eighths) !== 1) {
            return null;
        }

        try {
            return $rentals->closingPrice($rental, $period, (int) $this->odometer_km, (int) $this->fuel_eighths, $this->pricedDamages());
        } catch (OperationRefusedException) {
            return null;
        }
    }

    /**
     * Linha com valor ainda ilegível fica de fora da prévia; ao gravar, a validação já recusou essas linhas.
     *
     * @return list<array{description: string, cents: int}>
     */
    private function pricedDamages(): array
    {
        $priced = [];

        foreach ($this->damages as $damage) {
            try {
                $priced[] = ['description' => mb_trim($damage['description']), 'cents' => Money::parse($damage['amount'])];
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        return $priced;
    }

    private function refuse(string $field, string $message): void
    {
        Log::channel('operacao')->info('[INFO] devolução recusada', [
            'rental_id' => $this->rentalId,
            'user_id' => Auth::id(),
            'message' => $message,
        ]);

        $this->addError($field, $message);
    }

    private function pickup(Rental $rental): ?Inspection
    {
        return Inspection::query()->where('rental_id', $rental->id)->where('kind', InspectionKind::Pickup)->first();
    }

    private function rental(): Rental
    {
        return Rental::query()->findOrFail($this->rentalId);
    }
}
