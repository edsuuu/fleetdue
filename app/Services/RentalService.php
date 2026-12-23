<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\InspectionKind;
use App\Domain\Period;
use App\Domain\RateSnapshot;
use App\Domain\RentalPricing;
use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Inspection;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

final readonly class RentalService
{
    public function __construct(
        private VehicleSchedule $schedule,
        private RentalPricing $pricing,
        private MaintenanceService $maintenances,
    ) {}

    /**
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function reserve(Customer $customer, Vehicle $vehicle, Period $period, User $user): Rental
    {
        $rental = $this->schedule->write(function () use ($customer, $vehicle, $period, $user): Rental {
            if (! is_null($customer->refresh()->anonymized_at)) {
                throw new OperationRefusedException('Cliente anonimizado não pode alugar.');
            }

            $vehicle->refresh();
            $this->ensureActive($vehicle);
            $this->schedule->ensureFree($vehicle->id, $period);

            $rates = $this->currentRates(Category::query()->findOrFail($vehicle->category_id));

            return Rental::query()->create([
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'status' => RentalStatus::Reserved,
                'starts_at' => $period->start,
                'ends_at' => $period->end,
                'rate_snapshot' => $rates->toArray(),
                'estimated_total_cents' => $this->pricing->price($rates, $period->minutes())['total_cents'],
                'created_by' => $user->id,
            ]);
        });

        $this->log('[INFO] locação reservada', $rental);

        return $rental;
    }

    /**
     * O valor que reserve() gravaria agora para um carro da categoria nesse período.
     *
     * @throws OperationRefusedException
     */
    public function estimate(Category $category, Period $period): int
    {
        return $this->pricing->price($this->currentRates($category), $period->minutes())['total_cents'];
    }

    /**
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function reschedule(Rental $rental, Period $period): Rental
    {
        return $this->change($rental, RentalStatus::Reserved, '[INFO] período da reserva alterado', function (Rental $current) use ($period): void {
            $this->schedule->ensureFree($current->vehicle_id, $period, $current);

            $rates = RateSnapshot::fromArray($current->rate_snapshot);

            $current->fill([
                'starts_at' => $period->start,
                'ends_at' => $period->end,
                'estimated_total_cents' => $this->pricing->price($rates, $period->minutes())['total_cents'],
            ]);
        });
    }

    /**
     * O preço combinado não muda com a troca, nem quando a categoria é outra.
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function swapVehicle(Rental $rental, Vehicle $vehicle): Rental
    {
        return $this->change($rental, RentalStatus::Reserved, '[INFO] veículo da reserva trocado', function (Rental $current) use ($vehicle): void {
            $this->ensureActive($vehicle->refresh());
            $this->schedule->ensureFree($vehicle->id, new Period($current->starts_at, $current->ends_at), $current);

            $current->fill(['vehicle_id' => $vehicle->id]);
        });
    }

    /**
     * @throws OperationRefusedException
     */
    public function cancel(Rental $rental): Rental
    {
        return $this->change($rental, RentalStatus::Reserved, '[INFO] reserva cancelada', function (Rental $current): void {
            $current->fill(['status' => RentalStatus::Cancelled]);
        });
    }

    /**
     * Entrega o carro: o início vira agora e o fim combinado fica gravado. Reserva cujo fim já passou
     * precisa de um novo; fora disso o novo fim é ignorado, porque mudar o período é na ficha.
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function pickUp(Rental $rental, ?DateTimeImmutable $newEnd = null): Rental
    {
        return $this->change($rental, RentalStatus::Reserved, '[INFO] carro retirado', function (Rental $current) use ($newEnd): void {
            $period = $this->pickUpPeriod($current, $newEnd);

            $this->ensureLicensed(Customer::query()->findOrFail($current->customer_id), $period->end);
            $this->schedule->ensureFree($current->vehicle_id, $period, $current);

            $current->fill([
                'status' => RentalStatus::Open,
                'starts_at' => $period->start,
                'ends_at' => $period->end,
                'contracted_ends_at' => $period->end,
                'estimated_total_cents' => $this->pricing->price(RateSnapshot::fromArray($current->rate_snapshot), $period->minutes())['total_cents'],
            ]);
        });
    }

    /**
     * O período que a retirada gravaria se fosse agora.
     *
     * @throws OperationRefusedException
     */
    public function pickUpPeriod(Rental $rental, ?DateTimeImmutable $newEnd = null): Period
    {
        $end = $rental->ends_at->isFuture() ? $rental->ends_at : $newEnd;

        if (is_null($end) || $end <= now()) {
            throw new OperationRefusedException('O fim previsto já passou. Informe o novo fim para fazer a retirada.');
        }

        return new Period(now(), $end);
    }

    /**
     * Recebe o carro: o fim vira agora, o valor sai do uso real e o que o atraso alcançou sai do caminho,
     * tudo na mesma transação e com o mesmo "agora". O fim combinado não muda.
     *
     * @param  array<int, array{description: string, cents: int}>  $damages
     * @param  array{rentals?: array<int, int|null>, maintenances?: array<int, bool>}  $decisions  reserva alcançada => veículo substituto, ou nulo para cancelar; manutenção alcançada => verdadeiro adia para a devolução, falso cancela
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function close(Rental $rental, int $odometerKm, int $fuelEighths, array $damages = [], array $decisions = []): Rental
    {
        return $this->change($rental, RentalStatus::Open, '[INFO] carro devolvido', function (Rental $current) use ($odometerKm, $fuelEighths, $damages, $decisions): void {
            $period = $this->returnPeriod($current);
            $price = $this->closingPrice($current, $period, $odometerKm, $fuelEighths, $damages);

            $this->clearTheWay($current, $period, $decisions['rentals'] ?? [], $decisions['maintenances'] ?? []);

            $current->charges()->createMany($price['lines']);
            $current->fill([
                'status' => RentalStatus::Closed,
                'ends_at' => $period->end,
                'total_cents' => $price['total_cents'],
            ]);

            Vehicle::query()->findOrFail($current->vehicle_id)->update(['odometer_km' => $odometerKm]);
        });
    }

    /**
     * O período que a devolução gravaria se fosse agora.
     *
     * @throws OperationRefusedException
     */
    public function returnPeriod(Rental $rental): Period
    {
        $now = now()->startOfSecond();

        if ($rental->starts_at->addMinute() > $now) {
            throw new OperationRefusedException('A devolução exige ao menos um minuto depois da retirada.');
        }

        return new Period($rental->starts_at, $now);
    }

    /**
     * O que o cliente deve por esse período, com a tarifa combinada e o que a vistoria encontrou.
     *
     * @param  array<int, array{description: string, cents: int}>  $damages
     * @return array{lines: list<array{kind: string, description: string, quantity: int, unit_cents: int, total_cents: int}>, total_cents: int}
     *
     * @throws OperationRefusedException
     */
    public function closingPrice(Rental $rental, Period $period, int $odometerKm, int $fuelEighths, array $damages): array
    {
        $pickup = Inspection::query()->where('rental_id', $rental->id)->where('kind', InspectionKind::Pickup)->first();

        if (is_null($pickup)) {
            throw new OperationRefusedException('A locação não tem vistoria de retirada: sem ela não há como calcular quilômetros e combustível.');
        }

        if ($odometerKm < $pickup->odometer_km) {
            throw new OperationRefusedException(sprintf('A quilometragem não pode ser menor que %d km, a da retirada.', $pickup->odometer_km));
        }

        return $this->pricing->price(
            RateSnapshot::fromArray($rental->rate_snapshot),
            $period->minutes(),
            $odometerKm - $pickup->odometer_km,
            $pickup->fuel_eighths - $fuelEighths,
            $damages,
        );
    }

    /**
     * @throws OperationRefusedException
     */
    public function ensureLicensed(Customer $customer, DateTimeImmutable $end): void
    {
        if (is_null($customer->cnh_number) || is_null($customer->cnh_expires_on)) {
            throw new OperationRefusedException('Cadastro sem CNH: preencha o número e a validade no cadastro do cliente.');
        }

        // Vale até o fim do dia do vencimento.
        if ($customer->cnh_expires_on->endOfDay() < $end) {
            throw new OperationRefusedException(sprintf(
                'A CNH do cliente vence em %s, antes do fim previsto da locação (%s).',
                $customer->cnh_expires_on->format('d/m/Y'),
                $end->format('d/m/Y'),
            ));
        }
    }

    /**
     * Aplica a decisão de cada ocupação alcançada. As reservas saem primeiro, para dar lugar às manutenções
     * adiadas. Decisão sobre o que não foi alcançado é ignorada: outra pessoa pode já ter resolvido.
     *
     * @param  array<int, int|null>  $replacements
     * @param  array<int, bool>  $postponements
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    private function clearTheWay(Rental $returning, Period $period, array $replacements, array $postponements): void
    {
        $undecided = [];
        $reservations = [];
        $postponed = [];
        $cancelled = [];

        foreach ($this->schedule->reachedBy($returning, $period) as $occupation) {
            if (! array_key_exists($occupation->id, $occupation instanceof Rental ? $replacements : $postponements)) {
                $undecided[] = sprintf('%s nº %d', $occupation instanceof Rental ? 'reserva' : 'manutenção', $occupation->id);
            } elseif ($occupation instanceof Rental) {
                $reservations[] = $occupation;
            } elseif ($postponements[$occupation->id]) {
                $postponed[] = $occupation;
            } else {
                $cancelled[] = $occupation;
            }
        }

        if ($undecided !== []) {
            throw new OperationRefusedException(sprintf('O atraso alcançou outras ocupações do carro. Decida o que fazer com: %s.', implode('; ', $undecided)));
        }

        foreach ($reservations as $reservation) {
            $vehicleId = $replacements[$reservation->id];

            if (is_null($vehicleId)) {
                $this->cancel($reservation);

                continue;
            }

            $this->swapVehicle($reservation, Vehicle::query()->findOrFail($vehicleId));
        }

        foreach ($cancelled as $maintenance) {
            $this->maintenances->cancel($maintenance);
        }

        $this->maintenances->postpone($postponed, $period->end, $returning);
    }

    /**
     * @throws OperationRefusedException
     */
    private function ensureStatus(Rental $rental, RentalStatus $expected): void
    {
        if ($rental->status === $expected) {
            return;
        }

        throw new OperationRefusedException(sprintf('Operação recusada: locação %s.', match ($rental->status) {
            RentalStatus::Reserved => 'ainda não retirada',
            RentalStatus::Open => 'já retirada',
            RentalStatus::Closed => 'já encerrada',
            RentalStatus::Cancelled => 'já cancelada',
        }));
    }

    /**
     * Relê a locação dentro da transação IMMEDIATE: clique duplo ou duas abas mudam o estado uma vez só.
     *
     * @param  Closure(Rental): void  $change
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    private function change(Rental $rental, RentalStatus $expected, string $message, Closure $change): Rental
    {
        $changed = $this->schedule->write(function () use ($rental, $expected, $change): Rental {
            $current = Rental::query()->findOrFail($rental->id);

            $this->ensureStatus($current, $expected);
            $change($current);
            $current->save();

            return $current;
        });

        // Quem chama pode estar numa transação maior (vistoria): só vai para o log o que ficou gravado.
        DB::afterCommit(fn () => $this->log($message, $changed));

        return $changed;
    }

    /**
     * @throws OperationRefusedException
     */
    private function ensureActive(Vehicle $vehicle): void
    {
        if (! $vehicle->active) {
            throw new OperationRefusedException('Veículo inativo não pode ser reservado.');
        }
    }

    /**
     * @throws OperationRefusedException
     */
    private function currentRates(Category $category): RateSnapshot
    {
        try {
            /** @var array<int, int> $tiers */
            $tiers = $category->rateTiers()->pluck('daily_cents', 'min_days')->all();

            return new RateSnapshot($tiers, $category->km_per_day, $category->extra_km_cents, $category->fuel_eighth_cents);
        } catch (InvalidArgumentException $exception) {
            Log::channel('operacao')->warning('[WARN] reserva recusada por tarifa incompleta', [
                'category_id' => $category->id,
                'message' => $exception->getMessage(),
            ]);

            throw new OperationRefusedException($exception->getMessage(), previous: $exception);
        }
    }

    private function log(string $message, Rental $rental): void
    {
        Log::channel('operacao')->info($message, [
            'rental_id' => $rental->id,
            'vehicle_id' => $rental->vehicle_id,
            'status' => $rental->status->value,
            'user_id' => Auth::id() ?? $rental->created_by,
        ]);
    }
}
