<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\InspectionPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $inspection_id
 * @property string $path
 * @property string|null $caption
 */
#[Fillable(['inspection_id', 'path', 'caption'])]
final class InspectionPhoto extends Model
{
    /** @use HasFactory<InspectionPhotoFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Inspection, $this>
     */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }
}
