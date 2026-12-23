<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\FineStatus;
use App\Domain\Plate;
use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Models\Fine;
use App\Models\Rental;
use App\Models\Vehicle;
use Closure;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

final readonly class FineService
{
    public function __construct(private VehicleSchedule $vehicleSchedule) {}

    /**
     * @param  array{notice_number: string, description: string, amount_cents: int, admin_fee_cents: int, due_on: string}  $attributes
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function register(string $plate, DateTimeImmutable $infractionAt, array $attributes): Fine
    {
        try {
            $plate = Plate::normalize($plate);
        } catch (InvalidArgumentException $exception) {
            throw new OperationRefusedException($exception->getMessage(), previous: $exception);
        }

        if ($infractionAt > now()) {
            throw new OperationRefusedException('A infração não pode estar no futuro.');
        }

        $fine = $this->vehicleSchedule->write(function () use ($plate, $infractionAt, $attributes): Fine {
            if (Fine::query()->where('notice_number', $attributes['notice_number'])->exists()) {
                throw new OperationRefusedException('Esse auto de infração já foi lançado.');
            }

            $vehicle = Vehicle::query()->where('plate', $plate)->first();

            if (is_null($vehicle)) {
                throw new OperationRefusedException(sprintf('Nenhum veículo da frota tem a placa %s.', Plate::format($plate)));
            }

            return Fine::query()->create([
                ...$attributes,
                'vehicle_id' => $vehicle->id,
                'rental_id' => $this->rentalAt($vehicle->id, $infractionAt)?->id,
                'infraction_at' => $infractionAt,
                'status' => FineStatus::Pending,
            ]);
        });

        $this->log('[INFO] multa lançada', $fine);

        return $fine;
    }

    /**
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function moveTo(Fine $fine, FineStatus $target): Fine
    {
        return $this->change($fine, '[INFO] estado da multa alterado', function (Fine $current) use ($target): void {
            if (! $current->status->canMoveTo($target, ! is_null($current->rental_id))) {
                throw new OperationRefusedException(sprintf(
                    'Multa %s não passa para %s.',
                    mb_strtolower($current->status->label()),
                    mb_strtolower($target->label()),
                ));
            }

            $current->update(['status' => $target]);
        });
    }

    /**
     * Para desfazer lançamento errado. Depois de repassada ou quitada a multa fica.
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function discard(Fine $fine): void
    {
        $this->change($fine, '[INFO] multa excluída', function (Fine $current): void {
            if ($current->status !== FineStatus::Pending) {
                throw new OperationRefusedException('Só multa pendente pode ser excluída.');
            }

            $current->delete();
        });
    }

    /**
     * Locação em aberto vale de starts_at em diante, mesmo depois do fim previsto: o carro ainda
     * está com o cliente. Na encerrada o início entra e o fim não.
     */
    private function rentalAt(int $vehicleId, DateTimeImmutable $moment): ?Rental
    {
        $moment = $moment->format('Y-m-d H:i:s');

        return Rental::query()
            ->where('vehicle_id', $vehicleId)
            ->where('starts_at', '<=', $moment)
            ->where(fn (Builder $query): Builder => $query
                ->where('status', RentalStatus::Open)
                ->orWhere(fn (Builder $closed): Builder => $closed
                    ->where('status', RentalStatus::Closed)
                    ->where('ends_at', '>', $moment)))
            ->first();
    }

    /**
     * @param  Closure(Fine): void  $change
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    private function change(Fine $fine, string $message, Closure $change): Fine
    {
        $changed = $this->vehicleSchedule->write(function () use ($fine, $change): Fine {
            $current = Fine::query()->find($fine->id);

            if (is_null($current)) {
                throw new OperationRefusedException('A multa já foi excluída.');
            }

            $change($current);

            return $current;
        });

        $this->log($message, $changed);

        return $changed;
    }

    private function log(string $message, Fine $fine): void
    {
        Log::channel('operacao')->info($message, [
            'fine_id' => $fine->id,
            'rental_id' => $fine->rental_id,
            'status' => $fine->status->value,
            'user_id' => Auth::id(),
        ]);
    }
}
