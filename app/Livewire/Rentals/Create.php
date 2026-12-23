<?php

declare(strict_types=1);

namespace App\Livewire\Rentals;

use App\Domain\Cpf;
use App\Domain\Period;
use App\Domain\Plate;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalService;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Livewire\Component;

final class Create extends Component
{
    public string $customer_id = '';

    public string $vehicle_id = '';

    public string $starts_at = '';

    public string $ends_at = '';

    /** O atalho da disponibilidade chega pela URL; tudo é validado de novo ao reservar. */
    public function mount(): void
    {
        $this->vehicle_id = $this->fromQuery('veiculo');
        $this->starts_at = $this->fromQuery('inicio');
        $this->ends_at = $this->fromQuery('fim');
    }

    public function reserve(RentalService $rentals): void
    {
        /** @var array{customer_id: string, vehicle_id: string, starts_at: string, ends_at: string} $input */
        $input = $this->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:today'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at', 'after:now'],
        ], [
            'starts_at.after_or_equal' => 'O início não pode ser antes de hoje.',
            'ends_at.after' => 'O fim precisa ser depois do início e de agora.',
        ], [
            'customer_id' => 'cliente',
            'vehicle_id' => 'veículo',
            'starts_at' => 'início',
            'ends_at' => 'fim',
        ]);

        /** @var User $user */
        $user = Auth::user();

        try {
            $rental = $rentals->reserve(
                Customer::query()->findOrFail((int) $input['customer_id']),
                Vehicle::query()->findOrFail((int) $input['vehicle_id']),
                new Period(new DateTimeImmutable($input['starts_at']), new DateTimeImmutable($input['ends_at'])),
                $user,
            );
        } catch (VehicleUnavailableException|OperationRefusedException $exception) {
            Log::channel('operacao')->info('[INFO] reserva recusada', [
                'vehicle_id' => $input['vehicle_id'],
                'user_id' => $user->id,
                'message' => $exception->getMessage(),
            ]);

            $this->addError('vehicle_id', $exception->getMessage());

            return;
        }

        session()->flash('status', sprintf('Reserva nº %d criada.', $rental->id));

        $this->redirectRoute('rentals.index', navigate: true);
    }

    public function render(): View
    {
        // ponytail: listas inteiras em <select>; com milhares de clientes, trocar por busca.
        return view('livewire.rentals.create', [
            'customers' => Customer::query()->whereNull('anonymized_at')->orderBy('name')->get()
                ->mapWithKeys(fn (Customer $customer): array => [
                    $customer->id => sprintf('%s (CPF %s)', $customer->name, is_null($customer->cpf) ? 'não informado' : Cpf::mask($customer->cpf)),
                ]),
            'vehicles' => Vehicle::query()->where('active', true)->with('category')->orderBy('brand')->orderBy('model')->get()
                ->mapWithKeys(fn (Vehicle $vehicle): array => [
                    $vehicle->id => sprintf('%s %s, %s (%s)', $vehicle->brand, $vehicle->model, Plate::format($vehicle->plate), $vehicle->category?->name),
                ]),
        ]);
    }

    private function fromQuery(string $key): string
    {
        $value = request()->query($key);

        return is_string($value) ? $value : '';
    }
}
