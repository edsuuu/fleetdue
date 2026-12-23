<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Domain\Period;
use App\Models\Vehicle;
use App\Services\FineService;
use App\Services\MaintenanceService;
use Illuminate\Database\Seeder;

final class FleetExtrasSeeder extends Seeder
{
    /**
     * Usa os carros que o DemoSeeder deixa sem reserva: uma manutenção, uma revisão vencida e uma multa.
     */
    public function run(MaintenanceService $maintenances, FineService $fines): void
    {
        [$inShop, $due, $fined] = Vehicle::query()->orderByDesc('id')->limit(3)->get()->all();

        $maintenances->schedule(
            $inShop,
            new Period(now()->addDays(2)->setTime(8, 0), now()->addDays(3)->setTime(18, 0)),
            'Revisão',
            'Troca de óleo e filtros',
        );

        $due->update(['next_service_km' => $due->odometer_km]);

        $fines->register($fined->plate, now()->subDays(20)->setTime(14, 30)->toDateTimeImmutable(), [
            'notice_number' => 'DEMO000001',
            'description' => 'Excesso de velocidade até 20%',
            'amount_cents' => 13_016,
            'admin_fee_cents' => 0,
            'due_on' => now()->addDays(30)->format('Y-m-d'),
        ]);
    }
}
