<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Period;
use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\Vehicle;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class MaintenanceService
{
    public function __construct(private VehicleSchedule $vehicleSchedule) {}

    /**
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function schedule(Vehicle $vehicle, Period $period, string $kind, ?string $description): Maintenance
    {
        $maintenance = $this->vehicleSchedule->write(function () use ($vehicle, $period, $kind, $description): Maintenance {
            $this->vehicleSchedule->ensureFree($vehicle->id, $period);

            return Maintenance::query()->create([
                'vehicle_id' => $vehicle->id,
                'starts_at' => $period->start,
                'ends_at' => $period->end,
                'kind' => $kind,
                'description' => $description,
            ]);
        });

        $this->log('[INFO] manutenção agendada', $maintenance);

        return $maintenance;
    }

    /**
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function reschedule(Maintenance $maintenance, Period $period): Maintenance
    {
        return $this->change($maintenance, '[INFO] manutenção remarcada', function (Maintenance $current) use ($period): void {
            $this->vehicleSchedule->ensureFree($current->vehicle_id, $period, $current);

            $current->update(['starts_at' => $period->start, 'ends_at' => $period->end]);
        });
    }

    /**
     * Passa para depois da devolução as manutenções que o atraso alcançou, uma atrás da outra, cada uma
     * com a mesma duração. Chame dentro de VehicleSchedule::write().
     *
     * @param  list<Maintenance>  $maintenances  em ordem de início
     * @param  Rental  $returning  a locação sendo fechada, que ainda consta como na rua
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function postpone(array $maintenances, DateTimeImmutable $start, Rental $returning): void
    {
        $periods = [];

        foreach ($maintenances as $index => $maintenance) {
            $duration = $maintenance->ends_at->getTimestamp() - $maintenance->starts_at->getTimestamp();
            $periods[$index] = new Period($start, $start->modify(sprintf('+%d seconds', $duration)));
            $start = $periods[$index]->end;
        }

        // Da última para a primeira: cada uma só ocupa o lugar que a seguinte já deixou.
        foreach (array_reverse($maintenances, true) as $index => $maintenance) {
            $this->change($maintenance, '[INFO] manutenção adiada pela devolução', function (Maintenance $current) use ($periods, $index, $maintenances, $returning): void {
                $this->vehicleSchedule->ensureFree($current->vehicle_id, $periods[$index], $returning, ...$maintenances);

                $current->update(['starts_at' => $periods[$index]->start, 'ends_at' => $periods[$index]->end]);
            });
        }
    }

    /**
     * @throws OperationRefusedException
     */
    public function ensureStarted(Maintenance $maintenance): void
    {
        if ($maintenance->starts_at->greaterThanOrEqualTo(now()->startOfSecond())) {
            throw new OperationRefusedException('A manutenção ainda não começou: cancele ou remarque.');
        }
    }

    /**
     * Concluir durante encurta o período até agora; depois do fim previsto, o período fica como estava.
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function complete(Maintenance $maintenance, int $costCents, int $odometerKm): Maintenance
    {
        return $this->change($maintenance, '[INFO] manutenção concluída', function (Maintenance $current) use ($costCents, $odometerKm): void {
            $this->ensureStarted($current);
            $this->ensureCarReturned($current);

            $vehicle = Vehicle::query()->findOrFail($current->vehicle_id);

            if ($odometerKm < $vehicle->odometer_km) {
                throw new OperationRefusedException(sprintf(
                    'A quilometragem não pode ser menor que a do carro, que está com %s km.',
                    number_format($vehicle->odometer_km, 0, ',', '.'),
                ));
            }

            $now = now()->startOfSecond();

            $current->update([
                'ends_at' => $current->ends_at->min($now),
                'cost_cents' => $costCents,
                'odometer_km' => $odometerKm,
                'completed_at' => $now,
            ]);

            $vehicle->update(['odometer_km' => $odometerKm]);
        });
    }

    /**
     * Apaga a linha; o registro do que foi cancelado fica na auditoria.
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    public function cancel(Maintenance $maintenance): void
    {
        $this->change($maintenance, '[INFO] manutenção cancelada', function (Maintenance $current): void {
            $current->delete();
        });
    }

    /**
     * Manutenção concluída não se adia nem se cancela: em cima de um atraso, trancaria a devolução.
     *
     * @throws OperationRefusedException
     */
    private function ensureCarReturned(Maintenance $maintenance): void
    {
        $rental = Rental::query()
            ->where('vehicle_id', $maintenance->vehicle_id)
            ->where('status', RentalStatus::Open)
            ->occupying(new Period($maintenance->starts_at, $maintenance->ends_at))
            ->first();

        if (! is_null($rental)) {
            throw new OperationRefusedException(sprintf('O carro ainda está na rua (locação nº %d). Registre a devolução antes de concluir.', $rental->id));
        }
    }

    /**
     * Relê dentro da transação IMMEDIATE: o que outra aba já concluiu ou cancelou não muda mais.
     *
     * @param  Closure(Maintenance): void  $change
     *
     * @throws OperationRefusedException
     * @throws VehicleUnavailableException
     */
    private function change(Maintenance $maintenance, string $message, Closure $change): Maintenance
    {
        $changed = $this->vehicleSchedule->write(function () use ($maintenance, $change): Maintenance {
            $current = Maintenance::query()->find($maintenance->id);

            if (is_null($current)) {
                throw new OperationRefusedException('A manutenção já foi cancelada.');
            }

            if (! is_null($current->completed_at)) {
                throw new OperationRefusedException('A manutenção já foi concluída.');
            }

            $change($current);

            return $current;
        });

        // Pode estar dentro da devolução: só vai para o log o que ficou gravado.
        DB::afterCommit(fn () => $this->log($message, $changed));

        return $changed;
    }

    private function log(string $message, Maintenance $maintenance): void
    {
        Log::channel('operacao')->info($message, [
            'maintenance_id' => $maintenance->id,
            'vehicle_id' => $maintenance->vehicle_id,
            'user_id' => Auth::id(),
        ]);
    }
}
