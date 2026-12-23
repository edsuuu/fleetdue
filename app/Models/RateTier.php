<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\RateTierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * As colunas estão aqui porque a tabela nasce em SQL cru, que o Larastan não lê.
 *
 * @property int $id
 * @property int $category_id
 * @property int $min_days
 * @property int $daily_cents
 */
#[Fillable(['category_id', 'min_days', 'daily_cents'])]
final class RateTier extends Model implements AuditableContract
{
    use Auditable;

    /** @use HasFactory<RateTierFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_days' => 'integer',
            'daily_cents' => 'integer',
        ];
    }
}
