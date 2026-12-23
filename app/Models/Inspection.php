<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\InspectionKind;
use Carbon\CarbonImmutable;
use Database\Factories\InspectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Não é auditada: não se edita, e o texto livre das observações ficaria na auditoria para sempre.
 *
 * @property int $id
 * @property int $rental_id
 * @property InspectionKind $kind
 * @property int $odometer_km
 * @property int $fuel_eighths
 * @property array<string, bool> $checklist
 * @property string|null $notes
 * @property int $user_id
 * @property CarbonImmutable $created_at
 */
#[Fillable(['rental_id', 'kind', 'odometer_km', 'fuel_eighths', 'checklist', 'notes', 'user_id'])]
final class Inspection extends Model
{
    /** @use HasFactory<InspectionFactory> */
    use HasFactory;

    /** Itens conferidos no carro, na retirada e na devolução. */
    public const array CHECKLIST = [
        'spare_tire' => 'Estepe',
        'tools' => 'Macaco e chave de roda',
        'triangle' => 'Triângulo',
        'documents' => 'Documento do veículo',
        'mats' => 'Tapetes',
    ];

    /**
     * @return BelongsTo<Rental, $this>
     */
    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    /**
     * @return HasMany<InspectionPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(InspectionPhoto::class)->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => InspectionKind::class,
            'odometer_km' => 'integer',
            'fuel_eighths' => 'integer',
            'checklist' => 'array',
        ];
    }
}
