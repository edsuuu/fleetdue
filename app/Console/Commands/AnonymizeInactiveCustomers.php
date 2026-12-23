<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\OperationRefusedException;
use App\Models\Customer;
use App\Models\Inspection;
use App\Services\CustomerPrivacy;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use PDOException;

final class AnonymizeInactiveCustomers extends Command
{
    protected $signature = 'fleetdue:anonimizar-inativos {--anos= : Anos sem locação (padrão: FLEETDUE_RETENTION_YEARS)}';

    protected $description = 'Anonimiza clientes sem locação há N anos';

    public function handle(CustomerPrivacy $privacy): int
    {
        $years = filter_var(
            $this->option('anos') ?? config()->integer('fleetdue.retention_years'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if ($years === false) {
            $this->components->error('Informe --anos com um número inteiro a partir de 1. Nada foi alterado.');

            return self::FAILURE;
        }

        $cutoff = now()->subYears($years);
        $anonymized = 0;
        $skipped = 0;
        $failed = 0;

        // updated_at protege quem acabou de ser cadastrado ou atualizado e ainda não alugou.
        $inactive = Customer::query()
            ->whereNull('anonymized_at')
            ->where('updated_at', '<', $cutoff)
            ->whereDoesntHave('rentals', fn (Builder $rentals): Builder => $rentals->where('ends_at', '>=', $cutoff));

        foreach ($inactive->lazyById() as $customer) {
            try {
                // O lote foi lido antes: a inatividade é conferida de novo na transação IMMEDIATE que apaga.
                $stillInactive = DB::transaction(function () use ($inactive, $customer, $privacy): bool {
                    if (! $inactive->clone()->whereKey($customer->id)->exists()) {
                        return false;
                    }

                    $privacy->anonymize($customer, null);
                    $this->deletePhotos($customer);

                    return true;
                });

                if (! $stillInactive) {
                    Log::channel('operacao')->info('[INFO] retenção pulou cliente', ['customer_id' => $customer->id, 'message' => 'cadastro mudou durante a execução']);
                    $this->components->warn(sprintf('Cliente nº %d pulado. O cadastro mudou enquanto o comando rodava.', $customer->id));
                    $skipped++;

                    continue;
                }

                $anonymized++;
            } catch (OperationRefusedException $exception) {
                Log::channel('operacao')->info('[INFO] retenção pulou cliente', ['customer_id' => $customer->id, 'message' => $exception->getMessage()]);
                $this->components->warn(sprintf('Cliente nº %d pulado. %s', $customer->id, $exception->getMessage()));
                $skipped++;
            } catch (PDOException|FilesystemException $exception) {
                Log::channel('operacao')->error('[ERRO] falha ao anonimizar cliente', ['customer_id' => $customer->id, 'exception' => $exception]);
                $this->components->error(sprintf('Cliente nº %d: falha ao gravar, nada foi alterado nele.', $customer->id));
                $failed++;
            }
        }

        // Quem foi anonimizado pela tela não entra no lote acima, e as fotos dele também vencem.
        $anonymizedWithPhotos = Customer::query()
            ->whereNotNull('anonymized_at')
            ->whereDoesntHave('rentals', fn (Builder $rentals): Builder => $rentals->where('ends_at', '>=', $cutoff))
            ->whereHas('rentals.inspections.photos');

        foreach ($anonymizedWithPhotos->lazyById() as $customer) {
            try {
                DB::transaction(fn () => $this->deletePhotos($customer));
                Log::channel('lgpd')->info('[INFO] fotos de vistoria apagadas', ['customer_id' => $customer->id]);
            } catch (PDOException|FilesystemException $exception) {
                Log::channel('operacao')->error('[ERRO] falha ao apagar fotos de vistoria', ['customer_id' => $customer->id, 'exception' => $exception]);
                $this->components->error(sprintf('Cliente nº %d: falha ao apagar as fotos.', $customer->id));
                $failed++;
            }
        }

        $this->components->info(sprintf('Anonimizados: %d. Pulados: %d.', $anonymized, $skipped));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Apaga as fotos e o texto livre das vistorias; quilometragem e combustível ficam com a locação.
     * Arquivo que não sai desfaz a anonimização deste cliente, que volta na próxima execução.
     *
     * @throws FilesystemException
     */
    private function deletePhotos(Customer $customer): void
    {
        $inspections = Inspection::query()
            ->with('photos')
            ->whereHas('rental', fn (Builder $rental): Builder => $rental->where('customer_id', $customer->id))
            ->get();

        foreach ($inspections as $inspection) {
            foreach ($inspection->photos as $photo) {
                Storage::disk('local')->delete($photo->path);
                $photo->delete();
            }

            $inspection->update(['notes' => null]);
        }
    }
}
