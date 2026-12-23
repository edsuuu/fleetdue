<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Inspection;
use App\Models\InspectionPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Só a linha: o teste que precisa do arquivo grava no disco.
 *
 * @extends Factory<InspectionPhoto>
 */
final class InspectionPhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inspection_id' => Inspection::factory(),
            'path' => 'inspections/'.fake()->unique()->lexify('????????????').'.jpg',
            'caption' => 'Frente',
        ];
    }
}
