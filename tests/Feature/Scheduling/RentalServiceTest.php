<?php

declare(strict_types=1);

use App\Domain\Period;
use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Maintenance;
use App\Models\RateTier;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalService;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo('2027-01-05 08:00:00');
    $this->service = resolve(RentalService::class);
    $this->vehicle = Vehicle::factory()->create();
    $this->customer = Customer::factory()->create();
    $this->user = User::factory()->create();
    $this->period = fn (string $start, string $end): Period => new Period(new DateTimeImmutable($start), new DateTimeImmutable($end));
    $this->reserve = fn (string $start, string $end, ?Vehicle $vehicle = null): Rental => $this->service
        ->reserve($this->customer, $vehicle ?? $this->vehicle, ($this->period)($start, $end), $this->user);
});

test('reserva copia a tarifa e grava o valor estimado', function (): void {
    $rental = ($this->reserve)('2027-01-10 10:00', '2027-01-12 13:00');

    expect($rental->refresh()->status)->toBe(RentalStatus::Reserved)
        ->and($rental->estimated_total_cents)->toBe(30_000)
        ->and($rental->rate_snapshot['tiers'])->toBe([1 => 12_000, 7 => 10_000])
        ->and($rental->created_by)->toBe($this->user->id)
        ->and($rental->starts_at->format('Y-m-d H:i:s'))->toBe('2027-01-10 10:00:00');
});

test('conflito diz qual ocupação está no caminho', function (): void {
    $rental = ($this->reserve)('2027-01-10 10:00', '2027-01-12 10:00');
    $maintenance = Maintenance::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-20 10:00:00', 'ends_at' => '2027-01-21 10:00:00']);

    expect(fn (): Rental => ($this->reserve)('2027-01-11 10:00', '2027-01-13 10:00'))
        ->toThrow(VehicleUnavailableException::class, sprintf('ocupado por locação nº %d de 10/01/2027 10:00 a 12/01/2027 10:00', $rental->id))
        ->and(fn (): Rental => ($this->reserve)('2027-01-20 10:00', '2027-01-23 10:00'))
        ->toThrow(VehicleUnavailableException::class, sprintf('ocupado por manutenção nº %d', $maintenance->id));
});

test('reserva é recusada quando a regra não deixa', function (Closure $arrange, string $message): void {
    $arrange($this->vehicle, $this->customer);

    expect(fn (): Rental => ($this->reserve)('2027-01-10 10:00', '2027-01-12 10:00'))->toThrow(OperationRefusedException::class, $message)
        ->and(Rental::query()->count())->toBe(0);
})->with([
    'veículo inativo' => [fn (Vehicle $vehicle): bool => $vehicle->update(['active' => false]), 'inativo'],
    'cliente anonimizado' => [fn (Vehicle $vehicle, Customer $customer): bool => $customer->forceFill(['anonymized_at' => now()])->save(), 'anonimizado'],
    'categoria sem tarifa' => [fn (Vehicle $vehicle): mixed => RateTier::query()->delete(), 'tarifa'],
]);

test('mudar o período recalcula pela tarifa copiada', function (): void {
    $rental = ($this->reserve)('2027-01-10 10:00', '2027-01-12 10:00');
    RateTier::query()->update(['daily_cents' => 99_900]);

    $changed = $this->service->reschedule($rental, ($this->period)('2027-01-11 10:00', '2027-01-14 10:00'));

    expect($changed->estimated_total_cents)->toBe(36_000)
        ->and($changed->starts_at->format('Y-m-d H:i:s'))->toBe('2027-01-11 10:00:00');
});

test('mudar o período ou o veículo não passa por cima de outra ocupação', function (): void {
    $other = Vehicle::factory()->create();
    $rental = ($this->reserve)('2027-01-10 10:00', '2027-01-12 10:00');
    ($this->reserve)('2027-01-20 10:00', '2027-01-22 10:00');
    ($this->reserve)('2027-01-11 10:00', '2027-01-13 10:00', $other);

    expect(fn (): Rental => $this->service->reschedule($rental, ($this->period)('2027-01-21 10:00', '2027-01-25 10:00')))->toThrow(VehicleUnavailableException::class)
        ->and(fn (): Rental => $this->service->swapVehicle($rental, $other))->toThrow(VehicleUnavailableException::class)
        ->and($rental->refresh()->vehicle_id)->toBe($this->vehicle->id);
});

test('trocar o veículo mantém o preço combinado e libera o anterior', function (): void {
    $category = Category::factory()->create();
    $category->rateTiers()->update(['daily_cents' => 50_000]);
    $other = Vehicle::factory()->for($category)->create();
    $rental = ($this->reserve)('2027-01-10 10:00', '2027-01-12 10:00');

    $swapped = $this->service->swapVehicle($rental, $other);

    expect($swapped->vehicle_id)->toBe($other->id)
        ->and($swapped->estimated_total_cents)->toBe(24_000)
        ->and(($this->reserve)('2027-01-10 10:00', '2027-01-12 10:00')->exists)->toBeTrue();
});

test('trocar para veículo inativo é recusado', function (): void {
    $rental = ($this->reserve)('2027-01-10 10:00', '2027-01-12 10:00');

    expect(fn (): Rental => $this->service->swapVehicle($rental, Vehicle::factory()->create(['active' => false])))->toThrow(OperationRefusedException::class);
});

test('cancelar libera o período, vale uma vez e fica na auditoria', function (): void {
    config(['audit.console' => true]);
    $rental = ($this->reserve)('2027-01-10 10:00', '2027-01-12 10:00');

    $this->service->cancel($rental);

    expect(fn (): Rental => $this->service->cancel($rental))->toThrow(OperationRefusedException::class, 'locação já cancelada')
        ->and(($this->reserve)('2027-01-10 10:00', '2027-01-12 10:00')->exists)->toBeTrue();

    $audits = DB::table('audits')->where(['auditable_type' => Rental::class, 'auditable_id' => $rental->id, 'event' => 'updated'])->get();

    expect($audits)->toHaveCount(1)
        ->and(json_decode((string) $audits[0]->old_values, true)['status'])->toBe('reserved')
        ->and(json_decode((string) $audits[0]->new_values, true)['status'])->toBe('cancelled');
});

test('só reserva muda de período, de veículo ou é cancelada', function (RentalStatus $status, string $message): void {
    $rental = ($this->reserve)('2027-01-10 10:00', '2027-01-12 10:00');
    Rental::query()->findOrFail($rental->id)->update(['status' => $status]);

    expect(fn (): Rental => $this->service->cancel($rental))->toThrow(OperationRefusedException::class, $message)
        ->and(fn (): Rental => $this->service->reschedule($rental, ($this->period)('2027-01-11 10:00', '2027-01-14 10:00')))->toThrow(OperationRefusedException::class, $message)
        ->and(fn (): Rental => $this->service->swapVehicle($rental, Vehicle::factory()->create()))->toThrow(OperationRefusedException::class, $message);
})->with([
    [RentalStatus::Open, 'locação já retirada'],
    [RentalStatus::Closed, 'locação já encerrada'],
    [RentalStatus::Cancelled, 'locação já cancelada'],
]);
