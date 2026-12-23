<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[Fillable(['category_id', 'plate', 'brand', 'model', 'year', 'color', 'odometer_km', 'next_service_km', 'active'])]
final class Vehicle extends Model implements AuditableContract
{
    use Auditable;

    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<Rental, $this>
     */
    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    /**
     * @return HasMany<Maintenance, $this>
     */
    public function maintenances(): HasMany
    {
        return $this->hasMany(Maintenance::class);
    }

    /**
     * @return HasMany<Fine, $this>
     */
    public function fines(): HasMany
    {
        return $this->hasMany(Fine::class);
    }

    public function isServiceDue(): bool
    {
        return $this->active && ! is_null($this->next_service_km) && $this->odometer_km >= $this->next_service_km;
    }

    /**
     * Mesma regra de isServiceDue(), para o banco. Veículo sem próxima revisão fica de fora.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function serviceDue(Builder $query): void
    {
        $query->where('active', true)->whereColumn('odometer_km', '>=', 'next_service_km');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'odometer_km' => 'integer',
            'next_service_km' => 'integer',
            'active' => 'boolean',
        ];
    }
}
