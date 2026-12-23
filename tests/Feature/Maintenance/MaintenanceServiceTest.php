<?php

declare(strict_types=1);

use App\Domain\Period;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Models\Customer;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\MaintenanceService;
use App\Services\RentalService;
use App\Services\VehicleSchedule;
use Illuminate\Support\Facades\DB;

function maintenancePeriod(string $start, string $end): Period
{
    return new Period(new DateTimeImmutable($start), new DateTimeImmutable($end));
}

beforeEach(function (): void {
    $this->travelTo('2027-01-05 08:00:00');
    $this->vehicle = Vehicle::factory()->create(['odometer_km' => 10_000]);
    $this->service = resolve(MaintenanceService::class);
    $this->booked = fn (): Maintenance => $this->service
        ->schedule($this->vehicle, maintenancePeriod('2027-01-10 08:00', '2027-01-12 18:00'), 'Revisão', null);
});

test('agenda e o veículo não aceita reserva no período', function (): void {
    $maintenance = ($this->booked)();

    expect(fn (): Rental => resolve(RentalService::class)->reserve(
        Customer::factory()->create(),
        $this->vehicle,
        maintenancePeriod('2027-01-11 10:00', '2027-01-13 10:00'),
        User::factory()->create(),
    ))->toThrow(VehicleUnavailableException::class, 'manutenção nº '.$maintenance->id);
});

test('não entra em cima de locação', function (): void {
    $rental = Rental::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-11 10:00:00', 'ends_at' => '2027-01-13 10:00:00']);

    expect($this->booked)->toThrow(VehicleUnavailableException::class, 'locação nº '.$rental->id)
        ->and(Maintenance::query()->count())->toBe(0);
});

test('remarca, inclusive por cima do próprio período', function (): void {
    $maintenance = $this->service->reschedule(($this->booked)(), maintenancePeriod('2027-01-11 08:00', '2027-01-14 18:00'));

    expect($maintenance->starts_at->format('d H:i'))->toBe('11 08:00')
        ->and($maintenance->ends_at->format('d H:i'))->toBe('14 18:00');
});

test('remarcar em cima de reserva é recusado e o período fica como estava', function (): void {
    $maintenance = ($this->booked)();
    Rental::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-20 10:00:00', 'ends_at' => '2027-01-22 10:00:00']);

    expect(fn (): Maintenance => $this->service->reschedule($maintenance, maintenancePeriod('2027-01-21 08:00', '2027-01-23 08:00')))
        ->toThrow(VehicleUnavailableException::class)
        ->and($maintenance->refresh()->starts_at->format('d H:i'))->toBe('10 08:00');
});

test('carro que não voltou impede agendar e remarcar', function (): void {
    $maintenance = $this->service->schedule($this->vehicle, maintenancePeriod('2027-02-01 08:00', '2027-02-02 08:00'), 'Pneus', null);
    Rental::factory()->for($this->vehicle)->open()->create(['starts_at' => '2027-01-02 10:00:00', 'ends_at' => '2027-01-04 10:00:00']);

    expect($this->booked)->toThrow(VehicleUnavailableException::class, 'carro ainda não voltou')
        ->and(fn (): Maintenance => $this->service->reschedule($maintenance, maintenancePeriod('2027-03-01 08:00', '2027-03-02 08:00')))
        ->toThrow(VehicleUnavailableException::class, 'carro ainda não voltou');
});

test('manutenção vencida impede outra no mesmo carro, mas ela mesma pode ser remarcada', function (): void {
    $maintenance = ($this->booked)();
    $this->travelTo('2027-01-13 08:00:00');

    expect(fn (): Maintenance => $this->service->schedule($this->vehicle, maintenancePeriod('2027-03-01 08:00', '2027-03-02 08:00'), 'Pneus', null))
        ->toThrow(VehicleUnavailableException::class, 'não foi concluída')
        ->and($this->service->reschedule($maintenance, maintenancePeriod('2027-01-13 08:00', '2027-01-15 08:00'))->isOverdue())->toBeFalse();
});

test('concluir antes do início é recusado com a orientação', function (string $now): void {
    $maintenance = ($this->booked)();
    $this->travelTo($now);

    expect(fn (): Maintenance => $this->service->complete($maintenance, 35_000, 10_100))
        ->toThrow(OperationRefusedException::class, 'A manutenção ainda não começou: cancele ou remarque')
        ->and($maintenance->refresh()->completed_at)->toBeNull();
})->with(['dias antes' => ['2027-01-05 08:00:00'], 'no segundo do início' => ['2027-01-10 08:00:00.500000']]);

test('concluir durante encurta o período e libera o carro dali em diante', function (): void {
    $maintenance = ($this->booked)();
    $this->travelTo('2027-01-11 09:30:00');

    $done = $this->service->complete($maintenance, 35_000, 10_100);

    expect($done->ends_at->format('Y-m-d H:i:s'))->toBe('2027-01-11 09:30:00')
        ->and($done->completed_at?->format('Y-m-d H:i:s'))->toBe('2027-01-11 09:30:00')
        ->and($done->only(['cost_cents', 'odometer_km']))->toBe(['cost_cents' => 35_000, 'odometer_km' => 10_100])
        ->and($this->vehicle->refresh()->odometer_km)->toBe(10_100)
        ->and(Rental::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-11 09:30:00', 'ends_at' => '2027-01-12 10:00:00'])->exists)->toBeTrue();
});

test('concluir depois do fim previsto mantém o fim, grava a conclusão e libera o carro', function (): void {
    $maintenance = ($this->booked)();
    $this->travelTo('2027-01-15 10:00:00');
    $march = maintenancePeriod('2027-03-01 08:00', '2027-03-02 08:00');

    expect(resolve(VehicleSchedule::class)->conflicts($this->vehicle->id, $march))->toHaveCount(1);

    $done = $this->service->complete($maintenance, 0, 10_000);

    expect($done->ends_at->format('Y-m-d H:i:s'))->toBe('2027-01-12 18:00:00')
        ->and($done->completed_at?->format('Y-m-d H:i:s'))->toBe('2027-01-15 10:00:00')
        ->and(resolve(VehicleSchedule::class)->conflicts($this->vehicle->id, $march))->toBeEmpty();
});

test('quilometragem menor que a do carro é recusada', function (): void {
    $maintenance = ($this->booked)();
    $this->travelTo('2027-01-11 09:00:00');

    expect(fn (): Maintenance => $this->service->complete($maintenance, 100, 9_999))
        ->toThrow(OperationRefusedException::class, '10.000 km')
        ->and($maintenance->refresh()->completed_at)->toBeNull()
        ->and($this->vehicle->refresh()->odometer_km)->toBe(10_000);
});

test('concluída não é concluída de novo, nem remarcada, nem cancelada', function (): void {
    $maintenance = ($this->booked)();
    $this->travelTo('2027-01-11 09:00:00');
    $this->service->complete($maintenance, 100, 10_000);

    expect(fn (): Maintenance => $this->service->complete($maintenance, 200, 10_000))->toThrow(OperationRefusedException::class, 'já foi concluída')
        ->and(fn (): Maintenance => $this->service->reschedule($maintenance, maintenancePeriod('2027-02-01 08:00', '2027-02-02 08:00')))->toThrow(OperationRefusedException::class)
        ->and(fn () => $this->service->cancel($maintenance))->toThrow(OperationRefusedException::class)
        ->and($maintenance->refresh()->cost_cents)->toBe(100);
});

test('cancelar apaga, libera a agenda e fica na auditoria', function (): void {
    config(['audit.console' => true]);
    $maintenance = ($this->booked)();

    $this->service->cancel($maintenance);

    expect(Maintenance::query()->count())->toBe(0)
        ->and(DB::table('audits')->where('auditable_type', Maintenance::class)->where('auditable_id', $maintenance->id)->pluck('event')->all())
        ->toContain('created', 'deleted')
        ->and(fn () => $this->service->cancel($maintenance))->toThrow(OperationRefusedException::class, 'já foi cancelada')
        ->and(($this->booked)()->exists)->toBeTrue();
});
