<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Category;
use App\Models\RateTier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
final class CategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->bothify('Categoria ??##'),
            'km_per_day' => 100,
            'extra_km_cents' => 150,
            'fuel_eighth_cents' => 4_000,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Category $category): void {
            RateTier::factory()->for($category)->create(['min_days' => 1, 'daily_cents' => 12_000]);
            RateTier::factory()->for($category)->create(['min_days' => 7, 'daily_cents' => 10_000]);
        });
    }
}
