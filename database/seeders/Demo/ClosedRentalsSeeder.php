<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Domain\InspectionKind;
use App\Domain\Period;
use App\Models\Customer;
use App\Models\Inspection;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

final class ClosedRentalsSeeder extends Seeder
{
    private const array CHECKLIST = ['spare_tire' => true, 'tools' => true, 'triangle' => true, 'documents' => true, 'mats' => true];

    /**
     * Passa pelos mesmos serviços da tela, com o relógio parado em cada momento, para o valor sair da conta
     * de verdade. As vistorias da demonstração não têm fotos.
     */
    public function run(RentalService $rentals): void
    {
        $user = User::query()->firstOrFail();
        [$mobi, $kwid, , , $corolla, $compass] = Vehicle::query()->orderBy('id')->get()->all();
        [$first, $second, $third] = Customer::query()->orderByDesc('id')->limit(3)->get()->all();
        $today = CarbonImmutable::today();

        // O Corolla está com o cliente na data da multa que o FleetExtrasSeeder lança.
        $past = [
            [$corolla, $first, $today->subDays(22)->setTime(9, 0), $today->subDays(18)->setTime(12, 0), 760, 6, []],
            [$mobi, $second, $today->subDays(12)->setTime(10, 0), $today->subDays(9)->setTime(10, 0), 210, 8, []],
            [$kwid, $third, $today->subDays(6)->setTime(8, 0), $today->subDays(4)->setTime(11, 0), 350, 5, [['description' => 'Risco no para-choque traseiro', 'cents' => 15_000]]],
        ];

        foreach ($past as [$vehicle, $customer, $start, $returnedAt, $kilometers, $fuelBack, $damages]) {
            // O combinado foi sempre às 9h do dia da volta: quem voltou depois paga pelo uso.
            $rental = $this->pickedUp($rentals, $customer, $vehicle, new Period($start, $returnedAt->setTime(9, 0)), $user);
            $odometerKm = $vehicle->odometer_km + $kilometers;

            CarbonImmutable::withTestNow($returnedAt, function () use ($rentals, $rental, $odometerKm, $fuelBack, $damages, $user): void {
                $rentals->close($rental, $odometerKm, $fuelBack, $damages);
                $this->inspect($rental, InspectionKind::Return, $odometerKm, $fuelBack, $user);
            });
        }

        // Devia ter voltado ontem, e o cliente seguinte já está esperando o mesmo carro.
        $late = new Period($today->subDays(3)->setTime(10, 0), $today->subDay()->setTime(10, 0));
        $next = new Period(now()->subHour()->startOfHour(), $today->addDays(2)->setTime(18, 0));

        $this->pickedUp($rentals, $first, $compass, $late, $user, fn (): Rental => $rentals->reserve($second, $compass, $next, $user));
    }

    /**
     * @param  (callable(): Rental)|null  $before  o que precisa entrar na agenda antes de o carro atrasar
     */
    private function pickedUp(RentalService $rentals, Customer $customer, Vehicle $vehicle, Period $period, User $user, ?callable $before = null): Rental
    {
        return CarbonImmutable::withTestNow($period->start, function () use ($rentals, $customer, $vehicle, $period, $user, $before): Rental {
            $rental = $rentals->pickUp($rentals->reserve($customer, $vehicle, $period, $user));
            $this->inspect($rental, InspectionKind::Pickup, $vehicle->odometer_km, 8, $user);

            if (! is_null($before)) {
                $before();
            }

            return $rental;
        });
    }

    private function inspect(Rental $rental, InspectionKind $kind, int $odometerKm, int $fuelEighths, User $user): void
    {
        Inspection::query()->create([
            'rental_id' => $rental->id,
            'kind' => $kind,
            'odometer_km' => $odometerKm,
            'fuel_eighths' => $fuelEighths,
            'checklist' => self::CHECKLIST,
            'notes' => null,
            'user_id' => $user->id,
        ]);
    }
}
