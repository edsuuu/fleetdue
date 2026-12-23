<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Customer;
use Faker\Provider\pt_BR\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
final class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake('pt_BR')->name(),
            'cpf' => new Person(fake('pt_BR'))->cpf(false),
            'cnh_number' => fake()->unique()->numerify('###########'),
            'cnh_category' => 'B',
            'cnh_expires_on' => now()->addYears(3),
            'birth_date' => '1990-05-20',
            'phone' => fake()->numerify('(11) 9####-####'),
            'email' => fake()->unique()->safeEmail(),
        ];
    }
}
