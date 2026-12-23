<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\FineStatus;
use App\Models\Fine;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Fine>
 */
final class FineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'rental_id' => null,
            'notice_number' => fake()->unique()->bothify('AIT########'),
            'infraction_at' => now()->subDays(10),
            'description' => 'Excesso de velocidade até 20%',
            'amount_cents' => 13_016,
            'admin_fee_cents' => 0,
            'due_on' => now()->addDays(30),
            'status' => FineStatus::Pending,
        ];
    }
}
