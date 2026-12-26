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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;

final class VehicleSchedule
{
    /**
     * Ocupações que impedem usar o veículo no período. Carro que não voltou e manutenção
     * vencida sem conclusão entram sempre, por mais distante que seja o período.
     *
     * @return Collection<int, Rental|Maintenance>
     */
    public function conflicts(int $vehicleId, Period $period, Rental|Maintenance ...$except): Collection
    {
        $except = collect($except);

        $rentals = Rental::query()
            ->where('vehicle_id', $vehicleId)
            ->occupying($period)
            ->whereKeyNot($except->whereInstanceOf(Rental::class)->pluck('id')->all())
            ->get();

        $maintenances = Maintenance::query()
            ->where('vehicle_id', $vehicleId)
            ->occupying($period)
            ->whereKeyNot($except->whereInstanceOf(Maintenance::class)->pluck('id')->all())
            ->get();

        return collect([...$rentals, ...$maintenances])->sortBy('starts_at')->values();
    }

    /**
     * O que a devolução nesse período alcança no mesmo carro, em ordem de início. Diferente de conflicts(),
     * só conta período que se cruza de fato: manutenção antiga esquecida sem conclusão não segura a devolução.
     *
     * @return Collection<int, Rental|Maintenance>
     */
    public function reachedBy(Rental $rental, Period $period): Collection
    {
        return $this->conflicts($rental->vehicle_id, $period, $rental)
            ->filter(fn (Rental|Maintenance $occupation): bool => $occupation->ends_at > $period->start)
            ->values();
    }

    /**
     * Veículos ativos livres no período inteiro. Mesma regra de conflicts(), sem uma consulta por carro.
     *
     * @return Builder<Vehicle>
     */
    public function available(Period $period): Builder
    {
        return Vehicle::query()
            ->where('active', true)
            ->whereNotIn('id', Rental::query()->occupying($period)->select('vehicle_id'))
            ->whereNotIn('id', Maintenance::query()->occupying($period)->select('vehicle_id'));
    }

    /**
     * A frota que a linha do tempo desenha: os ativos e o inativo que ainda tem ocupação na janela.
     *
     * @return Builder<Vehicle>
     */
    public function fleet(Period $window): Builder
    {
        // Agrupado: sem isto, um filtro de quem chama valeria só para o último "ou".
        return Vehicle::query()->where(fn (Builder $query): Builder => $query
            ->where('active', true)
            ->orWhereIn('id', Rental::query()->occupying($window)->select('vehicle_id'))
            ->orWhereIn('id', Maintenance::query()->occupying($window)->select('vehicle_id')));
    }

    /**
     * Ocupações desses veículos na janela, agrupadas por veículo e em ordem de início.
     *
     * @param  array<int, mixed>  $vehicleIds
     * @return Collection<int|string, Collection<int, Rental|Maintenance>>
     */
    public function occupations(array $vehicleIds, Period $window): Collection
    {
        $rentals = Rental::query()->with('customer')->whereIn('vehicle_id', $vehicleIds)->occupying($window)->get();
        $maintenances = Maintenance::query()->whereIn('vehicle_id', $vehicleIds)->occupying($window)->get();

        return collect([...$rentals, ...$maintenances])->sortBy('starts_at')->values()->groupBy('vehicle_id');
    }

    /**
     * Chame dentro de write(): a regra da ocupação vencida só vale com a leitura serializada.
     *
     * @throws VehicleUnavailableException
     */
    public function ensureFree(int $vehicleId, Period $period, Rental|Maintenance ...$except): void
    {
        $conflicts = $this->conflicts($vehicleId, $period, ...$except);

        if ($conflicts->isEmpty()) {
            return;
        }

        throw new VehicleUnavailableException(sprintf('Veículo indisponível: %s.', $conflicts->map($this->describe(...))->implode('; ')));
    }

    /**
     * Carro com reserva ou na rua não sai de circulação: a reserva ficaria sem carro. Chame dentro de write().
     *
     * @throws OperationRefusedException
     */
    public function ensureNoRentalAhead(int $vehicleId): void
    {
        $rentals = Rental::query()
            ->where('vehicle_id', $vehicleId)
            ->whereIn('status', [RentalStatus::Reserved, RentalStatus::Open])
            ->orderBy('id')
            ->pluck('id');

        if ($rentals->isEmpty()) {
            return;
        }

        throw new OperationRefusedException(sprintf(
            'Antes de desativar, cancele ou troque o veículo: locação nº %s.',
            $rentals->implode(', '),
        ));
    }

    /**
     * Única porta de escrita na agenda. Quem garante que não há sobreposição é o gatilho do banco;
     * aqui o erro dele vira uma mensagem para a tela. O BEGIN IMMEDIATE lança PDOException pura,
     * não QueryException, quando outro escritor segura o banco além do busy_timeout.
     * Tarifas, frota e multas gravam por aqui também, pela mesma transação e a mesma mensagem.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $operation
     * @return TResult
     *
     * @throws VehicleUnavailableException
     * @throws OperationRefusedException
     */
    public function write(Closure $operation): mixed
    {
        try {
            return DB::transaction($operation);
        } catch (PDOException $exception) {
            $error = $exception->getMessage();

            if (str_contains($error, 'vehicle_period_conflict')) {
                throw new VehicleUnavailableException('Veículo indisponível: outra ocupação entrou nesse período.', previous: $exception);
            }

            if (str_contains($error, 'UNIQUE constraint failed: rentals.vehicle_id')) {
                throw new VehicleUnavailableException('Veículo indisponível: carro ainda não voltou da locação anterior.', previous: $exception);
            }

            Log::channel('operacao')->error('[ERRO] falha ao gravar no banco', ['exception' => $exception]);

            throw new OperationRefusedException('Não foi possível gravar agora. Nada foi salvo; tente de novo.', previous: $exception);
        }
    }

    private function describe(Rental|Maintenance $occupation): string
    {
        $end = $occupation->ends_at->format('d/m/Y H:i');

        if ($occupation->isOverdue()) {
            return $occupation instanceof Rental
                ? sprintf('carro ainda não voltou (locação nº %d, prevista para %s)', $occupation->id, $end)
                : sprintf('manutenção nº %d não foi concluída (prevista para %s)', $occupation->id, $end);
        }

        return sprintf(
            'ocupado por %s nº %d de %s a %s',
            $occupation instanceof Rental ? 'locação' : 'manutenção',
            $occupation->id,
            $occupation->starts_at->format('d/m/Y H:i'),
            $end,
        );
    }
}
