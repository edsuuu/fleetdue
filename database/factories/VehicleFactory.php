<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Category;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
final class VehicleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'plate' => fake()->unique()->regexify('[A-Z]{3}[0-9][A-Z][0-9]{2}'),
            'brand' => 'Fiat',
            'model' => 'Argo',
            'year' => 2025,
            'color' => 'Prata',
            'odometer_km' => 10_000,
            'next_service_km' => 20_000,
            'active' => true,
        ];
    }
}
