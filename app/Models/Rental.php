<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Period;
use App\Domain\RentalStatus;
use Carbon\CarbonImmutable;
use Database\Factories\RentalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * As colunas estão aqui porque a tabela nasce em SQL cru, que o Larastan não lê.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $vehicle_id
 * @property RentalStatus $status
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property CarbonImmutable|null $contracted_ends_at
 * @property int $estimated_total_cents
 * @property int|null $total_cents
 * @property int $created_by
 * @property array{tiers: array<int, int>, km_per_day: int|null, extra_km_cents: int, fuel_eighth_cents: int} $rate_snapshot
 */
#[Fillable([
    'customer_id', 'vehicle_id', 'status', 'starts_at', 'ends_at', 'contracted_ends_at',
    'rate_snapshot', 'estimated_total_cents', 'total_cents', 'created_by',
])]
final class Rental extends Model implements AuditableContract
{
    use Auditable;

    /** @use HasFactory<RentalFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<Inspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class)->orderBy('id');
    }

    /**
     * @return HasMany<Fine, $this>
     */
    public function fines(): HasMany
    {
        return $this->hasMany(Fine::class);
    }

    /**
     * @return HasMany<RentalCharge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(RentalCharge::class)->orderBy('id');
    }

    public function isOverdue(): bool
    {
        return $this->status === RentalStatus::Open && $this->ends_at->lessThanOrEqualTo(now());
    }

    /**
     * Carro que não voltou não tem hora para voltar: a locação vencida ocupa dali em diante, sem fim.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function occupying(Builder $query, Period $period): void
    {
        $query->whereNot('status', RentalStatus::Cancelled)
            ->where('starts_at', '<', $period->end)
            ->where(fn (Builder $end): Builder => $end
                ->where('ends_at', '>', $period->start)
                ->orWhere(fn (Builder $overdue): Builder => $overdue
                    ->where('status', RentalStatus::Open)
                    ->where('ends_at', '<=', now())));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RentalStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'contracted_ends_at' => 'immutable_datetime',
            'rate_snapshot' => 'array',
            'estimated_total_cents' => 'integer',
            'total_cents' => 'integer',
        ];
    }
}
