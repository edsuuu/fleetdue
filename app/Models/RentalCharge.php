<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\RentalChargeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Não é auditado: nasce no fechamento e não se edita. A locação auditada guarda o total e quem fechou.
 *
 * @property int $id
 * @property int $rental_id
 * @property string $kind
 * @property string $description
 * @property int $quantity
 * @property int $unit_cents
 * @property int $total_cents
 */
#[Fillable(['rental_id', 'kind', 'description', 'quantity', 'unit_cents', 'total_cents'])]
final class RentalCharge extends Model
{
    /** @use HasFactory<RentalChargeFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Rental, $this>
     */
    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_cents' => 'integer',
            'total_cents' => 'integer',
        ];
    }
}
