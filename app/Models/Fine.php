<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\FineStatus;
use Carbon\CarbonImmutable;
use Database\Factories\FineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * O Larastan lê as colunas da migration como texto; os tipos reais vêm dos casts.
 *
 * @property int $id
 * @property int $vehicle_id
 * @property int|null $rental_id
 * @property string $notice_number
 * @property CarbonImmutable $infraction_at
 * @property string $description
 * @property int $amount_cents
 * @property int $admin_fee_cents
 * @property CarbonImmutable $due_on
 * @property FineStatus $status
 */
#[Fillable([
    'vehicle_id', 'rental_id', 'notice_number', 'infraction_at', 'description',
    'amount_cents', 'admin_fee_cents', 'due_on', 'status',
])]
final class Fine extends Model implements AuditableContract
{
    use Auditable;

    /** @use HasFactory<FineFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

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
            'infraction_at' => 'immutable_datetime',
            'amount_cents' => 'integer',
            'admin_fee_cents' => 'integer',
            'due_on' => 'immutable_date',
            'status' => FineStatus::class,
        ];
    }
}
