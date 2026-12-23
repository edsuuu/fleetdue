<?php

declare(strict_types=1);

use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Exceptions\VehicleUnavailableException;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\RentalCharge;
use App\Models\Vehicle;
use App\Services\MaintenanceService;
use App\Services\RentalService;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../Support/overlaps.php';

beforeEach(function (): void {
    $this->travelTo('2027-01-13 12:00:00');
    $this->service = resolve(RentalService::class);
    $this->vehicle = Vehicle::factory()->create(['odometer_km' => 10_000]);
    $this->free = Vehicle::factory()->create();
    $this->rental = Rental::factory()->for($this->vehicle)->open()->create([
        'starts_at' => '2027-01-10 10:00:00',
        'ends_at' => '2027-01-12 10:00:00',
    ]);
    Inspection::factory()->for($this->rental)->create(['odometer_km' => 10_000, 'fuel_eighths' => 8]);

    $this->reserved = fn (string $start, string $end): Rental => Rental::factory()->for($this->vehicle)->create(['starts_at' => $start, 'ends_at' => $end]);
    $this->shop = fn (string $start, string $end): Maintenance => Maintenance::factory()->for($this->vehicle)->create(['starts_at' => $start, 'ends_at' => $end]);
    $this->close = fn (array $rentals = [], array $maintenances = []): Rental => $this->service
        ->close($this->rental, 10_000, 8, [], ['rentals' => $rentals, 'maintenances' => $maintenances]);
});

afterEach(function (): void {
    expect(countOverlaps())->toBe(0);
});

test('sem decisão para tudo o que o atraso alcançou, nada é gravado', function (): void {
    $reservation = ($this->reserved)('2027-01-13 09:00:00', '2027-01-15 09:00:00');
    $maintenance = ($this->shop)('2027-01-12 14:00:00', '2027-01-12 18:00:00');

    expect(fn (): Rental => ($this->close)())
        ->toThrow(OperationRefusedException::class, sprintf('manutenção nº %d; reserva nº %d', $maintenance->id, $reservation->id))
        ->and(fn (): Rental => ($this->close)([$reservation->id => $this->free->id]))->toThrow(OperationRefusedException::class, sprintf('manutenção nº %d', $maintenance->id))
        ->and($this->rental->refresh()->status)->toBe(RentalStatus::Open)
        ->and($reservation->refresh()->vehicle_id)->toBe($this->vehicle->id)
        ->and($this->vehicle->refresh()->odometer_km)->toBe(10_000)
        ->and(RentalCharge::query()->count())->toBe(0);
});

test('a reserva alcançada troca de veículo e mantém período e valor', function (): void {
    $reservation = ($this->reserved)('2027-01-13 09:00:00', '2027-01-15 09:00:00');

    $closed = ($this->close)([$reservation->id => $this->free->id]);

    expect($closed->ends_at->format('d/m H:i'))->toBe('13/01 12:00')
        ->and($closed->contracted_ends_at?->format('d/m H:i'))->toBe('12/01 10:00')
        ->and($closed->total_cents)->toBe(3 * 12_000 + 2 * 2_000)
        ->and($reservation->refresh()->only(['vehicle_id', 'status', 'estimated_total_cents']))->toBe(['vehicle_id' => $this->free->id, 'status' => RentalStatus::Reserved, 'estimated_total_cents' => 24_000])
        ->and($reservation->starts_at->format('d/m H:i'))->toBe('13/01 09:00');
});

test('a reserva alcançada pode ser cancelada', function (): void {
    $reservation = ($this->reserved)('2027-01-13 09:00:00', '2027-01-15 09:00:00');

    ($this->close)([$reservation->id => null]);

    expect($reservation->refresh()->status)->toBe(RentalStatus::Cancelled)->and($this->rental->refresh()->status)->toBe(RentalStatus::Closed);
});

test('a manutenção alcançada é adiada para a devolução, com a mesma duração', function (string $start, string $end, string $newEnd): void {
    $maintenance = ($this->shop)($start, $end);

    ($this->close)([], [$maintenance->id => true]);

    expect($maintenance->refresh()->starts_at->format('d/m H:i:s'))->toBe('13/01 12:00:00')
        ->and($maintenance->ends_at->format('d/m H:i:s'))->toBe($newEnd)
        ->and($this->rental->refresh()->ends_at->format('d/m H:i:s'))->toBe('13/01 12:00:00');
})->with([
    'em andamento' => ['2027-01-13 08:00:00', '2027-01-13 18:00:00', '13/01 22:00:00'],
    'já vencida' => ['2027-01-12 14:00:00', '2027-01-12 18:00:00', '13/01 16:00:00'],
]);

test('a manutenção alcançada pode ser cancelada', function (): void {
    $maintenance = ($this->shop)('2027-01-13 08:00:00', '2027-01-13 18:00:00');

    ($this->close)([], [$maintenance->id => false]);

    expect(Maintenance::query()->count())->toBe(0)->and($this->rental->refresh()->status)->toBe(RentalStatus::Closed);
});

test('várias ocupações saem do caminho no mesmo fechamento', function (): void {
    $first = ($this->shop)('2027-01-12 11:00:00', '2027-01-12 13:00:00');
    $reservation = ($this->reserved)('2027-01-12 14:00:00', '2027-01-13 09:00:00');
    $second = ($this->shop)('2027-01-13 10:00:00', '2027-01-13 13:00:00');
    $later = ($this->reserved)('2027-01-20 10:00:00', '2027-01-22 10:00:00');

    ($this->close)([$reservation->id => $this->free->id], [$first->id => true, $second->id => true]);

    expect($first->refresh()->starts_at->format('H:i'))->toBe('12:00')
        ->and($first->ends_at->format('H:i'))->toBe('14:00')
        ->and($second->refresh()->starts_at->format('H:i'))->toBe('14:00')
        ->and($second->ends_at->format('H:i'))->toBe('17:00')
        ->and($reservation->refresh()->vehicle_id)->toBe($this->free->id)
        ->and($later->refresh()->vehicle_id)->toBe($this->vehicle->id);
});

test('decisão que não cabe desfaz tudo', function (): void {
    $maintenance = ($this->shop)('2027-01-13 08:00:00', '2027-01-13 18:00:00');
    $next = ($this->reserved)('2027-01-13 20:00:00', '2027-01-15 09:00:00');

    expect(fn (): Rental => ($this->close)([], [$maintenance->id => true]))
        ->toThrow(VehicleUnavailableException::class, 'locação nº '.$next->id)
        ->and($maintenance->refresh()->starts_at->format('H:i'))->toBe('08:00');

    Rental::factory()->for($this->free)->create(['starts_at' => '2027-01-13 11:00:00', 'ends_at' => '2027-01-14 11:00:00']);
    $this->travelTo('2027-01-13 21:00:00');

    expect(fn (): Rental => ($this->close)([$next->id => $this->free->id], [$maintenance->id => false]))
        ->toThrow(VehicleUnavailableException::class, 'Veículo indisponível')
        ->and(Maintenance::query()->whereKey($maintenance->id)->exists())->toBeTrue()
        ->and($this->rental->refresh()->status)->toBe(RentalStatus::Open)
        ->and(RentalCharge::query()->count())->toBe(0);
});

test('reserva que começa no minuto da devolução não é alcançada', function (): void {
    $next = ($this->reserved)('2027-01-13 12:00:00', '2027-01-15 09:00:00');

    ($this->close)();

    expect($next->refresh()->vehicle_id)->toBe($this->vehicle->id)->and($this->rental->refresh()->status)->toBe(RentalStatus::Closed);
});

test('manutenção lançada antes da retirada e nunca concluída não segura a devolução', function (): void {
    ($this->shop)('2027-01-08 08:00:00', '2027-01-08 18:00:00');

    expect(($this->close)()->status)->toBe(RentalStatus::Closed);
});

test('manutenção não é concluída com o carro na rua: ela trancaria a devolução', function (): void {
    $maintenance = ($this->shop)('2027-01-13 08:00:00', '2027-01-13 18:00:00');

    expect(fn (): Maintenance => resolve(MaintenanceService::class)->complete($maintenance, 0, 10_000))
        ->toThrow(OperationRefusedException::class, sprintf('O carro ainda está na rua (locação nº %d)', $this->rental->id));
});

test('troca, adiamento e fechamento ficam na auditoria', function (): void {
    config(['audit.console' => true]);
    $reservation = ($this->reserved)('2027-01-13 09:00:00', '2027-01-15 09:00:00');
    $maintenance = ($this->shop)('2027-01-12 14:00:00', '2027-01-12 18:00:00');
    DB::table('audits')->delete();

    ($this->close)([$reservation->id => null], [$maintenance->id => true]);

    $audits = DB::table('audits')->get()->map(fn (object $audit): string => class_basename((string) $audit->auditable_type).' '.$audit->auditable_id)->sort()->values()->all();

    expect($audits)->toBe(collect([
        'Maintenance '.$maintenance->id, 'Rental '.$this->rental->id, 'Rental '.$reservation->id,
    ])->sort()->values()->all());
});
