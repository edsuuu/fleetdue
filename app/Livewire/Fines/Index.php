<?php

declare(strict_types=1);

namespace App\Livewire\Fines;

use App\Domain\FineStatus;
use App\Domain\Money;
use App\Domain\Plate;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Livewire\Concerns\KeepsPageInRange;
use App\Models\Fine;
use App\Rules\MoneyRule;
use App\Services\FineService;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use KeepsPageInRange;
    use WithPagination;

    public string $filter = '';

    public bool $showForm = false;

    public string $plate = '';

    public string $infraction_at = '';

    public string $notice_number = '';

    public string $description = '';

    public string $amount = '';

    public string $admin_fee = '';

    public string $due_on = '';

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->reset('plate', 'infraction_at', 'notice_number', 'description', 'amount', 'due_on');
        $this->resetValidation();
        $this->admin_fee = Money::format(config()->integer('fleetdue.fine_admin_fee_cents'));
        $this->showForm = true;
    }

    public function save(FineService $fines): void
    {
        $this->plate = mb_strtoupper(str_replace(['-', ' '], '', mb_trim($this->plate)));
        $this->notice_number = mb_strtoupper(mb_trim($this->notice_number));
        $this->description = mb_trim($this->description);

        /** @var array{plate: string, infraction_at: string, notice_number: string, description: string, amount: string, admin_fee: string, due_on: string} $input */
        $input = $this->validate([
            'plate' => ['bail', 'required', $this->validPlate(...), Rule::exists('vehicles', 'plate')],
            'infraction_at' => ['required', 'date_format:Y-m-d\TH:i', 'before_or_equal:now'],
            'notice_number' => ['required', 'string', 'max:40', Rule::unique('fines', 'notice_number')],
            'description' => ['required', 'string', 'max:200'],
            'amount' => ['bail', 'required', new MoneyRule(1)],
            'admin_fee' => ['bail', 'nullable', new MoneyRule],
            'due_on' => ['required', 'date_format:Y-m-d'],
        ], [
            'plate.exists' => 'Nenhum veículo da frota tem essa placa.',
            'infraction_at.before_or_equal' => 'A infração não pode estar no futuro.',
            'notice_number.unique' => 'Esse auto de infração já foi lançado.',
        ], [
            'plate' => 'placa',
            'infraction_at' => 'data e hora da infração',
            'notice_number' => 'auto de infração',
            'description' => 'descrição',
            'amount' => 'valor',
            'admin_fee' => 'taxa administrativa',
            'due_on' => 'vencimento',
        ]);

        try {
            $fine = $fines->register($input['plate'], new DateTimeImmutable($input['infraction_at']), [
                'notice_number' => $input['notice_number'],
                'description' => $input['description'],
                'amount_cents' => Money::parse($input['amount']),
                'admin_fee_cents' => $input['admin_fee'] === '' ? 0 : Money::parse($input['admin_fee']),
                'due_on' => $input['due_on'],
            ]);
        } catch (OperationRefusedException|VehicleUnavailableException $exception) {
            $this->logRefusal($exception->getMessage());
            $this->addError('plate', $exception->getMessage());

            return;
        }

        $this->showForm = false;
        $this->resetPage();
        $this->dispatch('toast', variant: 'success', text: is_null($fine->rental_id)
            ? 'Multa lançada: sem locação no momento da infração.'
            : sprintf('Multa lançada na locação nº %d, de %s.', $fine->rental_id, $fine->rental?->customer?->name));
    }

    public function charge(int $fineId, FineService $fines): void
    {
        $this->act(fn (): Fine => $fines->moveTo(Fine::query()->findOrFail($fineId), FineStatus::Charged), 'Multa repassada ao cliente.');
    }

    public function pay(int $fineId, FineService $fines): void
    {
        $this->act(fn (): Fine => $fines->moveTo(Fine::query()->findOrFail($fineId), FineStatus::Paid), 'Multa quitada.');
    }

    public function discard(int $fineId, FineService $fines): void
    {
        $this->act(fn () => $fines->discard(Fine::query()->findOrFail($fineId)), 'Multa excluída.');
    }

    public function dismiss(): void
    {
        $this->showForm = false;
    }

    public function render(): View
    {
        $status = FineStatus::tryFrom($this->filter);

        $query = Fine::query()
            ->with(['vehicle', 'rental.customer'])
            ->unless(is_null($status), fn ($query) => $query->where('status', $status))
            ->latest('infraction_at')
            ->orderByDesc('id');

        $fines = $this->paginateInRange($query)
            ->through(fn (Fine $fine): array => [
                'id' => $fine->id,
                'notice_number' => $fine->notice_number,
                'description' => $fine->description,
                'plate' => (string) $fine->vehicle?->plate,
                'infraction_at' => $fine->infraction_at->format('d/m/Y H:i'),
                'rental_id' => $fine->rental_id,
                'customer' => $fine->rental?->customer?->name,
                'amount_cents' => $fine->amount_cents,
                'admin_fee_cents' => $fine->admin_fee_cents,
                'total_cents' => $fine->amount_cents + $fine->admin_fee_cents,
                'due_on' => $fine->due_on->format('d/m/Y'),
                'status' => $fine->status,
                'next' => match (true) {
                    $fine->status->canMoveTo(FineStatus::Charged, ! is_null($fine->rental_id)) => ['charge', 'Repassar ao cliente'],
                    $fine->status->canMoveTo(FineStatus::Paid, ! is_null($fine->rental_id)) => ['pay', 'Quitar'],
                    default => null,
                },
                'state' => match ($fine->status) {
                    FineStatus::Pending => 'maintenance',
                    FineStatus::Charged => 'reserved',
                    FineStatus::Paid => 'open',
                },
            ]);

        return view('livewire.fines.index', ['fines' => $fines, 'statuses' => FineStatus::cases()]);
    }

    /**
     * Ações de linha: o resultado, bom ou ruim, vira aviso na tela.
     *
     * @param  Closure(): mixed  $action
     */
    private function act(Closure $action, string $done): void
    {
        try {
            $action();
        } catch (OperationRefusedException|VehicleUnavailableException $exception) {
            $this->logRefusal($exception->getMessage());
            $this->dispatch('toast', variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->dispatch('toast', variant: 'success', text: $done);
    }

    private function logRefusal(string $message): void
    {
        Log::channel('operacao')->info('[INFO] multa recusada', ['user_id' => Auth::id(), 'message' => $message]);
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
