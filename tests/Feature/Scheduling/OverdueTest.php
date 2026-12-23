<?php

declare(strict_types=1);

use App\Domain\Period;
use App\Domain\RentalStatus;
use App\Exceptions\VehicleUnavailableException;
use App\Models\Customer;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalService;
use App\Services\VehicleSchedule;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo('2027-01-10 08:00:00');
    $this->vehicle = Vehicle::factory()->create();
    $this->schedule = resolve(VehicleSchedule::class);
    $this->service = resolve(RentalService::class);
    $this->nextMonth = new Period(new DateTimeImmutable('2027-02-15 10:00'), new DateTimeImmutable('2027-02-17 10:00'));
    $this->reserve = fn (Vehicle $vehicle, Period $period): Rental => $this->service
        ->reserve(Customer::factory()->create(), $vehicle, $period, User::factory()->create());
});

dataset('ocupações vencidas', [
    'carro que não voltou' => [
        fn (Vehicle $vehicle): Rental => Rental::factory()->for($vehicle)->open()->create(['starts_at' => '2027-01-08 10:00:00', 'ends_at' => '2027-01-10 10:00:00']),
        'carro ainda não voltou (locação nº',
        fn (Rental $rental): bool => $rental->update(['status' => RentalStatus::Closed]),
    ],
    'oficina que não concluiu' => [
        fn (Vehicle $vehicle): Maintenance => Maintenance::factory()->for($vehicle)->create(['starts_at' => '2027-01-08 10:00:00', 'ends_at' => '2027-01-10 10:00:00']),
        'não foi concluída',
        fn (Maintenance $maintenance): bool => $maintenance->update(['completed_at' => now()]),
    ],
]);

test('antes do fim previsto o futuro está livre; no fim previsto, não', function (Closure $occupy, string $message, Closure $release): void {
    $occupation = $occupy($this->vehicle);

    $this->travelTo('2027-01-10 09:59:59');
    expect($this->schedule->conflicts($this->vehicle->id, $this->nextMonth))->toBeEmpty();

    $this->travelTo('2027-01-10 10:00:00');
    expect($this->schedule->conflicts($this->vehicle->id, $this->nextMonth))->toHaveCount(1)
        ->and($this->schedule->conflicts($this->vehicle->id, $this->nextMonth, $occupation))->toBeEmpty();
})->with('ocupações vencidas');

test('ocupação vencida recusa reserva, mudança de período e troca até ser resolvida', function (Closure $occupy, string $message, Closure $release): void {
    $occupation = $occupy($this->vehicle);
    $sameVehicle = ($this->reserve)($this->vehicle, $this->nextMonth);
    $otherVehicle = ($this->reserve)(Vehicle::factory()->create(), $this->nextMonth);
    $march = new Period(new DateTimeImmutable('2027-03-10 10:00'), new DateTimeImmutable('2027-03-12 10:00'));

    $this->travelTo('2027-01-10 11:00:00');

    expect(fn (): Rental => ($this->reserve)($this->vehicle, $march))->toThrow(VehicleUnavailableException::class, $message)
        ->and(fn (): Rental => $this->service->reschedule($sameVehicle, $march))->toThrow(VehicleUnavailableException::class, $message)
        ->and(fn (): Rental => $this->service->swapVehicle($otherVehicle, $this->vehicle))->toThrow(VehicleUnavailableException::class, $message);

    $release($occupation);

    expect($this->schedule->conflicts($this->vehicle->id, $march))->toBeEmpty()
        ->and(($this->reserve)($this->vehicle, $march)->exists)->toBeTrue();
})->with('ocupações vencidas');

test('a conferência acontece dentro da transação de escrita', function (): void {
    Rental::factory()->for($this->vehicle)->open()->create(['starts_at' => '2027-01-08 10:00:00', 'ends_at' => '2027-01-10 07:00:00']);
    $customer = Customer::factory()->create();
    $user = User::factory()->create();
    $levels = [];
    $outside = DB::transactionLevel();
    DB::listen(function ($query) use (&$levels): void {
        if (str_contains((string) $query->sql, 'from "rentals"')) {
            $levels[] = DB::transactionLevel();
        }
    });

    expect(fn (): Rental => $this->service->reserve($customer, $this->vehicle, $this->nextMonth, $user))->toThrow(VehicleUnavailableException::class)
        ->and($levels)->not->toBeEmpty()
        ->and(min($levels))->toBeGreaterThan($outside);
});
