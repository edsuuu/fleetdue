<?php

declare(strict_types=1);

use App\Domain\FineStatus;
use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Models\Fine;
use App\Models\Rental;
use App\Models\Vehicle;
use App\Services\FineService;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo('2027-02-01 08:00:00');
    $this->vehicle = Vehicle::factory()->create(['plate' => 'ABC1D23']);
    $this->service = resolve(FineService::class);
    $this->register = fn (string $at, string $plate = 'abc-1d23', string $notice = 'AIT1'): Fine => $this->service->register(
        $plate,
        new DateTimeImmutable($at),
        ['notice_number' => $notice, 'description' => 'Excesso de velocidade', 'amount_cents' => 13_016, 'admin_fee_cents' => 1_500, 'due_on' => '2027-03-01'],
    );
    $this->closed = fn (): Rental => Rental::factory()->for($this->vehicle)->create([
        'status' => RentalStatus::Closed,
        'starts_at' => '2027-01-10 10:00:00',
        'ends_at' => '2027-01-12 10:00:00',
        'contracted_ends_at' => '2027-01-12 10:00:00',
    ]);
});

test('o início da locação entra e o fim não', function (string $at, bool $linked): void {
    $rental = ($this->closed)();

    expect(($this->register)($at)->rental_id)->toBe($linked ? $rental->id : null);
})->with([
    'um segundo antes' => ['2027-01-10 09:59:59', false],
    'no início' => ['2027-01-10 10:00:00', true],
    'um segundo antes do fim' => ['2027-01-12 09:59:59', true],
    'no fim' => ['2027-01-12 10:00:00', false],
]);

test('no encontro de duas locações a multa é de quem está começando', function (): void {
    ($this->closed)();
    $next = Rental::factory()->for($this->vehicle)->create([
        'status' => RentalStatus::Closed, 'starts_at' => '2027-01-12 10:00:00', 'ends_at' => '2027-01-14 10:00:00',
    ]);

    expect(($this->register)('2027-01-12 10:00:00')->rental_id)->toBe($next->id);
});

test('infração depois do fim previsto, com o carro ainda na rua, é da locação em aberto', function (): void {
    $rental = Rental::factory()->for($this->vehicle)->open()->create(['starts_at' => '2027-01-20 10:00:00', 'ends_at' => '2027-01-22 10:00:00']);

    $fine = ($this->register)('2027-01-30 15:00:00');

    expect($fine->rental_id)->toBe($rental->id)
        ->and($fine->rental?->customer_id)->toBe($rental->customer_id)
        ->and($fine->status)->toBe(FineStatus::Pending)
        ->and($fine->admin_fee_cents)->toBe(1_500)
        ->and(($this->register)('2027-01-20 09:00:00', notice: 'AIT2')->rental_id)->toBeNull();
});

test('reserva, cancelada e outro carro não levam a multa', function (): void {
    Rental::factory()->for($this->vehicle)->create(['starts_at' => '2027-01-10 10:00:00', 'ends_at' => '2027-01-12 10:00:00']);
    Rental::factory()->for($this->vehicle)->create(['status' => RentalStatus::Cancelled, 'starts_at' => '2027-01-13 10:00:00', 'ends_at' => '2027-01-15 10:00:00']);
    Rental::factory()->open()->create(['starts_at' => '2027-01-09 10:00:00', 'ends_at' => '2027-01-20 10:00:00']);

    expect(($this->register)('2027-01-11 10:00:00')->rental_id)->toBeNull()
        ->and(($this->register)('2027-01-14 10:00:00', notice: 'AIT2')->rental_id)->toBeNull();
});

test('recusa infração no futuro, placa de fora, placa torta e auto repetido', function (string $at, string $plate, string $message): void {
    ($this->register)('2027-01-10 10:00:00', notice: 'AIT9');

    expect(fn (): Fine => ($this->register)($at, $plate, $message === 'já foi lançado' ? 'AIT9' : 'AIT1'))
        ->toThrow(OperationRefusedException::class, $message)
        ->and(Fine::query()->count())->toBe(1);
})->with([
    'futuro' => ['2027-02-01 08:00:01', 'ABC1D23', 'futuro'],
    'placa de fora' => ['2027-01-10 10:00:00', 'ZZZ9Z99', 'Nenhum veículo da frota'],
    'placa torta' => ['2027-01-10 10:00:00', 'AB1', 'Placa inválida'],
    'auto repetido' => ['2027-01-10 10:00:00', 'ABC1D23', 'já foi lançado'],
]);

test('com locação, vai de pendente a repassada e a quitada, sem pular nem voltar', function (): void {
    config(['audit.console' => true]);
    ($this->closed)();
    $fine = ($this->register)('2027-01-11 10:00:00');

    expect(fn (): Fine => $this->service->moveTo($fine, FineStatus::Paid))->toThrow(OperationRefusedException::class)
        ->and($this->service->moveTo($fine, FineStatus::Charged)->status)->toBe(FineStatus::Charged)
        ->and(fn (): Fine => $this->service->moveTo($fine, FineStatus::Charged))->toThrow(OperationRefusedException::class)
        ->and($this->service->moveTo($fine, FineStatus::Paid)->status)->toBe(FineStatus::Paid)
        ->and(fn (): Fine => $this->service->moveTo($fine, FineStatus::Pending))->toThrow(OperationRefusedException::class)
        ->and(DB::table('audits')->where('auditable_type', Fine::class)->where('event', 'updated')->count())->toBe(2);
});

test('sem locação não há a quem repassar: a locadora quita direto', function (): void {
    $fine = ($this->register)('2027-01-11 10:00:00');

    expect(fn (): Fine => $this->service->moveTo($fine, FineStatus::Charged))->toThrow(OperationRefusedException::class)
        ->and($this->service->moveTo($fine, FineStatus::Paid)->status)->toBe(FineStatus::Paid);
});

test('só multa pendente pode ser excluída', function (): void {
    $fine = ($this->register)('2027-01-11 10:00:00');
    $paid = $this->service->moveTo(($this->register)('2027-01-11 11:00:00', notice: 'AIT2'), FineStatus::Paid);

    $this->service->discard($fine);

    expect(fn () => $this->service->discard($paid))->toThrow(OperationRefusedException::class)
        ->and(Fine::query()->pluck('notice_number')->all())->toBe(['AIT2']);
});
