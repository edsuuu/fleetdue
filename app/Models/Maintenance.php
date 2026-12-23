<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Period;
use Carbon\CarbonImmutable;
use Database\Factories\MaintenanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * As colunas estão aqui porque a tabela nasce em SQL cru, que o Larastan não lê.
 *
 * @property int $id
 * @property int $vehicle_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $kind
 * @property string|null $description
 * @property int|null $cost_cents
 * @property int|null $odometer_km
 * @property CarbonImmutable|null $completed_at
 */
#[Fillable(['vehicle_id', 'starts_at', 'ends_at', 'kind', 'description', 'cost_cents', 'odometer_km', 'completed_at'])]
final class Maintenance extends Model implements AuditableContract
{
    use Auditable;

    /** @use HasFactory<MaintenanceFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function isOverdue(): bool
    {
        return is_null($this->completed_at) && $this->ends_at->lessThanOrEqualTo(now());
    }

    /**
     * Manutenção vencida sem conclusão segura o carro na oficina: ocupa dali em diante, sem fim.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function occupying(Builder $query, Period $period): void
    {
        $query->where('starts_at', '<', $period->end)
            ->where(fn (Builder $end): Builder => $end
                ->where('ends_at', '>', $period->start)
                ->orWhere(fn (Builder $overdue): Builder => $overdue
                    ->whereNull('completed_at')
                    ->where('ends_at', '<=', now())));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'cost_cents' => 'integer',
            'odometer_km' => 'integer',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
