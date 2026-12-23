<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\RentalStatus;
use App\Models\Customer;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rental>
 */
final class RentalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'vehicle_id' => Vehicle::factory(),
            'status' => RentalStatus::Reserved,
            'starts_at' => now()->addDay()->startOfHour(),
            'ends_at' => now()->addDays(3)->startOfHour(),
            'rate_snapshot' => ['tiers' => [1 => 12_000, 7 => 10_000], 'km_per_day' => 100, 'extra_km_cents' => 150, 'fuel_eighth_cents' => 4_000],
            'estimated_total_cents' => 24_000,
            'created_by' => User::factory(),
        ];
    }

    public function open(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => RentalStatus::Open,
            'starts_at' => now()->subDay()->startOfHour(),
            'contracted_ends_at' => fn (array $final): mixed => $final['ends_at'],
        ]);
    }
}
