<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Rental;
use App\Models\RentalCharge;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RentalCharge>
 */
final class RentalChargeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rental_id' => Rental::factory(),
            'kind' => 'daily',
            'description' => 'Diárias',
            'quantity' => 2,
            'unit_cents' => 12_000,
            'total_cents' => 24_000,
        ];
    }
}
