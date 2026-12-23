<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Period;
use App\Exceptions\OperationRefusedException;
use App\Models\Category;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalService;
use Illuminate\Database\Seeder;

final class DemoSeeder extends Seeder
{
    private const string DEMO_PASSWORD = 'demonstracao';

    /**
     * Pessoas, CPFs e placas são inventados. As contas têm senha conhecida, por isso nunca em produção.
     */
    public function run(RentalService $rentals): void
    {
        if (app()->isProduction()) {
            throw new OperationRefusedException('DemoSeeder cria contas com senha conhecida e não roda em produção.');
        }

        if (Vehicle::query()->exists()) {
            $this->command?->warn('Já existem veículos cadastrados. A demonstração só entra em banco vazio.');

            return;
        }

        $this->call(RolesSeeder::class);

        $manager = $this->user('Gerente de Demonstração', 'gerente@example.com', 'Gerente');
        $this->user('Atendente de Demonstração', 'atendente@example.com', 'Atendente');

        $vehicles = $this->fleet();
        $customers = Customer::factory()->count(8)->create();

        foreach ([[0, 1, 3], [1, 2, 4], [2, 4, 11], [3, 6, 8], [4, 0, 1]] as [$index, $startsIn, $endsIn]) {
            $rentals->reserve(
                $customers[$index],
                $vehicles[$index],
                new Period(now()->addDays($startsIn)->setTime(9, 0), now()->addDays($endsIn)->setTime(9, 0)),
                $manager,
            );
        }

        foreach (glob(database_path('seeders/Demo/*.php')) ?: [] as $file) {
            /** @var class-string<Seeder> $seeder */
            $seeder = 'Database\\Seeders\\Demo\\'.basename($file, '.php');
            $this->call($seeder);
        }
    }

    private function user(string $name, string $email, string $role): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => self::DEMO_PASSWORD]);

        return $user->assignRole($role);
    }

    /**
     * @return list<Vehicle>
     */
    private function fleet(): array
    {
        $catalog = [
            ['Econômico', 100, 90, 3_500, [1 => 12_000, 7 => 10_000, 30 => 8_000], [['Fiat', 'Mobi'], ['Renault', 'Kwid'], ['Hyundai', 'HB20']]],
            ['Sedã', 150, 120, 4_500, [1 => 18_000, 7 => 15_500, 30 => 12_500], [['Chevrolet', 'Onix Plus'], ['Toyota', 'Corolla']]],
            ['SUV', null, 0, 5_500, [1 => 26_000, 7 => 22_000], [['Jeep', 'Compass'], ['Volkswagen', 'T-Cross']]],
        ];
        $vehicles = [];

        foreach ($catalog as [$name, $kmPerDay, $extraKmCents, $fuelEighthCents, $tiers, $models]) {
            $category = Category::query()->create([
                'name' => $name,
                'km_per_day' => $kmPerDay,
                'extra_km_cents' => $extraKmCents,
                'fuel_eighth_cents' => $fuelEighthCents,
            ]);

            foreach ($tiers as $minDays => $dailyCents) {
                $category->rateTiers()->create(['min_days' => $minDays, 'daily_cents' => $dailyCents]);
            }

            foreach ($models as [$brand, $model]) {
                $vehicles[] = Vehicle::factory()->for($category)->create(['brand' => $brand, 'model' => $model]);
            }
        }

        return $vehicles;
    }
}
