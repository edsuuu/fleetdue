<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\InspectionKind;
use App\Models\Inspection;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Inspection>
 */
final class InspectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rental_id' => Rental::factory()->open(),
            'kind' => InspectionKind::Pickup,
            'odometer_km' => 10_500,
            'fuel_eighths' => 6,
            'checklist' => ['spare_tire' => true, 'tools' => false],
            'notes' => 'Risco no para-choque.',
            'user_id' => User::factory(),
        ];
    }
}
