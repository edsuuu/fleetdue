<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[Fillable(['name', 'km_per_day', 'extra_km_cents', 'fuel_eighth_cents'])]
final class Category extends Model implements AuditableContract
{
    use Auditable;

    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /**
     * @return HasMany<RateTier, $this>
     */
    public function rateTiers(): HasMany
    {
        return $this->hasMany(RateTier::class);
    }

    /**
     * @return HasMany<Vehicle, $this>
     */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'km_per_day' => 'integer',
            'extra_km_cents' => 'integer',
            'fuel_eighth_cents' => 'integer',
        ];
    }
}
