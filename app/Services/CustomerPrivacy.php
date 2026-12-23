<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Cpf;
use App\Domain\FineStatus;
use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Models\Customer;
use App\Models\Fine;
use App\Models\Inspection;
use App\Models\InspectionPhoto;
use App\Models\Rental;
use App\Models\RentalCharge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;

/**
 * Tudo o que a LGPD pede sobre o cliente passa por aqui e fica registrado no canal "lgpd", sempre só com ids.
 */
final class CustomerPrivacy
{
    /**
     * Única forma de obter o dado completo para mostrar: registra antes de entregar.
     *
     * @return array{cpf: string|null, cnh_number: string|null}
     */
    public function reveal(Customer $customer, User $user): array
    {
        Log::channel('lgpd')->info('[INFO] dado completo aberto', ['customer_id' => $customer->id, 'user_id' => $user->id]);

        return [
            'cpf' => is_null($customer->cpf) ? null : Cpf::format($customer->cpf),
            'cnh_number' => $customer->cnh_number,
        ];
    }

    /**
     * @return array{cliente: array<string, mixed>, locacoes: list<array<string, mixed>>}
     */
    public function export(Customer $customer, User $user): array
    {
        Log::channel('lgpd')->info('[INFO] dados do cliente exportados', ['customer_id' => $customer->id, 'user_id' => $user->id]);

        return [
            'cliente' => [
                'nome' => $customer->name,
                'cpf' => is_null($customer->cpf) ? null : Cpf::format($customer->cpf),
                'cnh_numero' => $customer->cnh_number,
                'cnh_categoria' => $customer->cnh_category,
                'cnh_validade' => $customer->cnh_expires_on?->format('Y-m-d'),
                'nascimento' => $customer->birth_date?->format('Y-m-d'),
                'telefone' => $customer->phone,
                'email' => $customer->email,
                'cadastrado_em' => $customer->created_at?->format('Y-m-d H:i:s'),
                'anonimizado_em' => $customer->anonymized_at?->format('Y-m-d H:i:s'),
            ],
            'locacoes' => array_values($customer->rentals()->with(['vehicle', 'fines', 'charges', 'inspections.photos'])->oldest('starts_at')->get()
                ->map(fn (Rental $rental): array => $this->exportRental($rental))
                ->all()),
        ];
    }

    /**
     * Motivos que impedem apagar quem é o cliente. A mesma lista vale para a tela e para o comando.
     *
     * @return list<string>
     */
    public function blockers(Customer $customer): array
    {
        if (! is_null($customer->anonymized_at)) {
            return ['o cadastro já foi anonimizado'];
        }

        $blockers = [];
        $active = $customer->rentals()->whereIn('status', [RentalStatus::Reserved, RentalStatus::Open])->orderBy('id')->get();

        foreach ($active as $rental) {
            $blockers[] = $rental->status === RentalStatus::Open
                ? sprintf('locação nº %d em aberto', $rental->id)
                : sprintf('reserva nº %d ativa', $rental->id);
        }

        $pending = Fine::query()
            ->where('status', FineStatus::Pending)
            ->whereRelation('rental', 'customer_id', $customer->id)
            ->orderBy('id')
            ->get();

        foreach ($pending as $fine) {
            $blockers[] = sprintf('multa %s pendente (locação nº %d)', $fine->notice_number, $fine->rental_id);
        }

        return $blockers;
    }

    /**
     * A conferência e a gravação vão na mesma transação IMMEDIATE: nenhuma reserva entra no meio.
     * Nenhum campo pessoal entra na auditoria (Customer::$auditExclude), então não há o que apagar lá.
     *
     * @param  User|null  $user  nulo quando quem anonimiza é o comando de retenção
     *
     * @throws OperationRefusedException
     * @throws PDOException
     */
    public function anonymize(Customer $customer, ?User $user): void
    {
        DB::transaction(function () use ($customer, $user): void {
            $customer->refresh();
            $blockers = $this->blockers($customer);

            if ($blockers !== []) {
                throw new OperationRefusedException(sprintf('Não é possível anonimizar: %s.', implode('; ', $blockers)));
            }

            $customer->forceFill([
                'name' => 'Cliente anonimizado',
                'cpf' => null,
                'cnh_number' => null,
                'cnh_category' => null,
                'cnh_expires_on' => null,
                'birth_date' => null,
                'phone' => null,
                'email' => null,
                'anonymized_at' => now(),
            ])->save();

            // Dentro da transação: se o registro não puder ser escrito, nada é apagado.
            Log::channel('lgpd')->info('[INFO] cliente anonimizado', [
                'customer_id' => $customer->id,
                'user_id' => $user?->id,
                'origin' => is_null($user) ? 'comando' : 'tela',
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function exportRental(Rental $rental): array
    {
        return [
            'numero' => $rental->id,
            'situacao' => $rental->status->label(),
            'veiculo' => sprintf('%s %s', $rental->vehicle?->brand, $rental->vehicle?->model),
            'placa' => $rental->vehicle?->plate,
            'inicio' => $rental->starts_at->format('Y-m-d H:i:s'),
            'fim' => $rental->ends_at->format('Y-m-d H:i:s'),
            'fim_combinado' => $rental->contracted_ends_at?->format('Y-m-d H:i:s'),
            'valor_estimado_centavos' => $rental->estimated_total_cents,
            'valor_total_centavos' => $rental->total_cents,
            'lancamentos' => array_values($rental->charges->map(fn (RentalCharge $charge): array => [
                'descricao' => $charge->description,
                'quantidade' => $charge->quantity,
                'valor_unitario_centavos' => $charge->unit_cents,
                'valor_total_centavos' => $charge->total_cents,
            ])->all()),
            'vistorias' => array_values($rental->inspections->map(fn (Inspection $inspection): array => [
                'tipo' => $inspection->kind->label(),
                'feita_em' => $inspection->created_at->format('Y-m-d H:i:s'),
                'quilometragem' => $inspection->odometer_km,
                'combustivel_oitavos' => $inspection->fuel_eighths,
                'conferido' => array_values(array_intersect_key(Inspection::CHECKLIST, array_filter($inspection->checklist))),
                'observacoes' => $inspection->notes,
                'fotos' => array_values($inspection->photos->map(fn (InspectionPhoto $photo): array => ['legenda' => $photo->caption])->all()),
            ])->all()),
            'multas' => array_values($rental->fines->map(fn (Fine $fine): array => [
                'auto' => $fine->notice_number,
                'infracao_em' => $fine->infraction_at->format('Y-m-d H:i:s'),
                'descricao' => $fine->description,
                'valor_centavos' => $fine->amount_cents,
                'taxa_centavos' => $fine->admin_fee_cents,
                'vencimento' => $fine->due_on->format('Y-m-d'),
                'situacao' => $fine->status->label(),
            ])->all()),
        ];
    }
}
