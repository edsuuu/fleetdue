<?php

declare(strict_types=1);

use App\Exceptions\VehicleUnavailableException;
use App\Models\Customer;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\VehicleSchedule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../Support/overlaps.php';

beforeEach(function (): void {
    $this->vehicleId = Vehicle::factory()->create()->id;
    $this->customerId = Customer::factory()->create()->id;
    $this->userId = User::factory()->create()->id;

    $this->insertRental = fn (string $start, string $end, string $status = 'reserved', ?int $vehicleId = null): int => DB::table('rentals')->insertGetId([
        'customer_id' => $this->customerId,
        'vehicle_id' => $vehicleId ?? $this->vehicleId,
        'status' => $status,
        'starts_at' => $start,
        'ends_at' => $end,
        'rate_snapshot' => '{}',
        'estimated_total_cents' => 0,
        'created_by' => $this->userId,
    ]);

    $this->insertMaintenance = fn (string $start, string $end, ?int $vehicleId = null): int => DB::table('maintenances')->insertGetId([
        'vehicle_id' => $vehicleId ?? $this->vehicleId,
        'starts_at' => $start,
        'ends_at' => $end,
        'kind' => 'Revisão',
    ]);
});

test('INSERT direto sobreposto é recusado pelo banco', function (string $start, string $end): void {
    ($this->insertRental)('2027-01-10 10:00:00', '2027-01-12 10:00:00');

    expect(fn (): int => ($this->insertRental)($start, $end))->toThrow(QueryException::class, 'vehicle_period_conflict')
        ->and(fn (): int => ($this->insertMaintenance)($start, $end))->toThrow(QueryException::class, 'vehicle_period_conflict')
        ->and(countOverlaps())->toBe(0);
})->with([
    'igual' => ['2027-01-10 10:00:00', '2027-01-12 10:00:00'],
    'dentro' => ['2027-01-11 10:00:00', '2027-01-11 11:00:00'],
    'por fora' => ['2027-01-01 10:00:00', '2027-01-30 10:00:00'],
    'pega o começo' => ['2027-01-09 10:00:00', '2027-01-10 10:00:01'],
    'pega o fim' => ['2027-01-12 09:59:59', '2027-01-13 10:00:00'],
]);

test('período encostado é aceito', function (): void {
    ($this->insertRental)('2027-01-10 10:00:00', '2027-01-12 10:00:00');
    ($this->insertRental)('2027-01-12 10:00:00', '2027-01-13 10:00:00');
    ($this->insertMaintenance)('2027-01-09 10:00:00', '2027-01-10 10:00:00');

    expect(Rental::query()->count())->toBe(2)->and(Maintenance::query()->count())->toBe(1);
});

test('manutenção também bloqueia locação e outra manutenção', function (): void {
    ($this->insertMaintenance)('2027-01-10 10:00:00', '2027-01-12 10:00:00');

    expect(fn (): int => ($this->insertRental)('2027-01-11 10:00:00', '2027-01-13 10:00:00'))->toThrow(QueryException::class, 'vehicle_period_conflict')
        ->and(fn (): int => ($this->insertMaintenance)('2027-01-11 10:00:00', '2027-01-13 10:00:00'))->toThrow(QueryException::class, 'vehicle_period_conflict');
});

test('UPDATE direto não cria sobreposição', function (): void {
    $other = Vehicle::factory()->create()->id;
    ($this->insertRental)('2027-01-10 10:00:00', '2027-01-12 10:00:00');
    $later = ($this->insertRental)('2027-01-20 10:00:00', '2027-01-22 10:00:00');
    $elsewhere = ($this->insertRental)('2027-01-10 10:00:00', '2027-01-12 10:00:00', vehicleId: $other);
    $cancelled = ($this->insertRental)('2027-01-10 10:00:00', '2027-01-12 10:00:00', 'cancelled');
    $maintenance = ($this->insertMaintenance)('2027-02-01 10:00:00', '2027-02-02 10:00:00');

    $attempts = [
        'período' => fn (): int => DB::table('rentals')->where('id', $later)->update(['starts_at' => '2027-01-11 10:00:00']),
        'troca de veículo' => fn (): int => DB::table('rentals')->where('id', $elsewhere)->update(['vehicle_id' => $this->vehicleId]),
        'reativar cancelada' => fn (): int => DB::table('rentals')->where('id', $cancelled)->update(['status' => 'reserved']),
        'manutenção' => fn (): int => DB::table('maintenances')->where('id', $maintenance)->update(['starts_at' => '2027-01-21 10:00:00']),
    ];

    foreach ($attempts as $attempt) {
        expect($attempt)->toThrow(QueryException::class, 'vehicle_period_conflict');
    }

    expect(countOverlaps())->toBe(0)
        ->and(DB::table('rentals')->where('id', $later)->update(['ends_at' => '2027-01-23 10:00:00']))->toBe(1);
});

test('data fora do formato canônico é recusada', function (string $start): void {
    expect(fn (): int => ($this->insertRental)($start, '2027-03-30 10:00:00'))->toThrow(QueryException::class, 'CHECK constraint failed')
        ->and(fn (): int => ($this->insertMaintenance)($start, '2027-03-30 10:00:00'))->toThrow(QueryException::class, 'CHECK constraint failed');
})->with(['2027-01-10T10:00:00', '2027-1-10 10:00', '2027-01-10 10:00', '2027-02-30 10:00:00', '2027-01-10', '2461416.5', '', '2027-04-01 10:00:00']);

test('só cabe uma locação em aberto por veículo', function (): void {
    ($this->insertRental)('2027-01-10 10:00:00', '2027-01-12 10:00:00', 'open');

    expect(fn (): int => ($this->insertRental)('2027-01-20 10:00:00', '2027-01-22 10:00:00', 'open'))
        ->toThrow(QueryException::class, 'UNIQUE constraint failed: rentals.vehicle_id');
});

test('a porta de escrita traduz o erro do banco e desfaz tudo', function (string $status, string $start, string $end): void {
    ($this->insertRental)('2027-01-10 10:00:00', '2027-01-12 10:00:00', $status);

    expect(fn (): mixed => resolve(VehicleSchedule::class)->write(function () use ($status, $start, $end): void {
        ($this->insertRental)('2027-06-10 10:00:00', '2027-06-12 10:00:00');
        ($this->insertRental)($start, $end, $status);
    }))->toThrow(VehicleUnavailableException::class)
        ->and(Rental::query()->count())->toBe(1);
})->with([
    'sobreposição' => ['reserved', '2027-01-11 10:00:00', '2027-01-13 10:00:00'],
    'duas abertas' => ['open', '2027-01-20 10:00:00', '2027-01-22 10:00:00'],
]);

test('carga aleatória termina sem sobreposição', function (): void {
    mt_srand(20_261_222);
    $vehicles = [$this->vehicleId, Vehicle::factory()->create()->id, Vehicle::factory()->create()->id];
    $accepted = 0;
    $refused = 0;

    for ($attempt = 0; $attempt < 1_500; $attempt++) {
        $start = new DateTimeImmutable('2027-01-01 00:00:00')->modify(sprintf('+%d hours', mt_rand(0, 24 * 60)));
        $period = [$start->format('Y-m-d H:i:s'), $start->modify(sprintf('+%d hours', mt_rand(1, 96)))->format('Y-m-d H:i:s')];
        $vehicleId = $vehicles[mt_rand(0, 2)];
        $table = mt_rand(0, 3) === 0 ? 'maintenances' : 'rentals';
        $row = DB::table($table)->where('id', '>=', mt_rand(1, 200));

        try {
            match (mt_rand(0, 4)) {
                0, 1 => $table === 'rentals' ? ($this->insertRental)(...[...$period, 'reserved', $vehicleId]) : ($this->insertMaintenance)(...[...$period, $vehicleId]),
                2 => $row->limit(1)->update(['starts_at' => $period[0], 'ends_at' => $period[1], 'vehicle_id' => $vehicleId]),
                3 => DB::table('rentals')->where('id', mt_rand(1, 200))->update(['status' => 'cancelled']),
                4 => DB::table('rentals')->where('id', mt_rand(1, 200))->update(['status' => 'reserved']),
            };
            $accepted++;
        } catch (QueryException $exception) {
            expect($exception->getMessage())->toContain('vehicle_period_conflict');
            $refused++;
        }
    }

    expect(countOverlaps())->toBe(0)
        ->and($accepted)->toBeGreaterThan(100)
        ->and($refused)->toBeGreaterThan(100);
});
