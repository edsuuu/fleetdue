<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Maintenance;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Maintenance>
 */
final class MaintenanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'starts_at' => now()->addDay()->startOfHour(),
            'ends_at' => now()->addDays(2)->startOfHour(),
            'kind' => 'Revisão',
            'description' => 'Troca de óleo e filtros',
        ];
    }
}
