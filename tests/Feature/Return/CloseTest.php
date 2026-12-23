<?php

declare(strict_types=1);

use App\Domain\Period;
use App\Domain\RentalStatus;
use App\Exceptions\OperationRefusedException;
use App\Models\Customer;
use App\Models\Inspection;
use App\Models\Rental;
use App\Models\RentalCharge;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalService;
use App\Services\VehicleSchedule;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo('2027-01-10 10:00:00');
    $this->service = resolve(RentalService::class);
    $this->vehicle = Vehicle::factory()->create(['odometer_km' => 10_000]);
    $this->rental = Rental::factory()->for($this->vehicle)->open()->create([
        'starts_at' => '2027-01-10 10:00:00',
        'ends_at' => '2027-01-12 10:00:00',
    ]);
    $this->pickup = Inspection::factory()->for($this->rental)->create(['odometer_km' => 10_000, 'fuel_eighths' => 8]);
});

test('o fechamento grava as linhas da tabela da arquitetura', function (string $returnedAt, int $kilometers, int $fuelOut, int $fuelBack, array $damages, array $lines): void {
    $this->pickup->update(['fuel_eighths' => $fuelOut]);
    $this->travelTo($returnedAt);

    $closed = $this->service->close($this->rental, 10_000 + $kilometers, $fuelBack, $damages);

    $charges = $closed->charges->map(fn (RentalCharge $charge): array => [$charge->kind, $charge->quantity, $charge->unit_cents, $charge->total_cents])->all();

    expect($charges)->toBe($lines)
        ->and($closed->total_cents)->toBe(array_sum(array_column($lines, 3)))
        ->and($closed->refresh()->status)->toBe(RentalStatus::Closed);
})->with([
    '2 h' => ['2027-01-10 12:00:00', 0, 8, 8, [], [['daily', 1, 12_000, 12_000]]],
    '2 d 0 h 40' => ['2027-01-12 10:40:00', 0, 8, 8, [], [['daily', 2, 12_000, 24_000]]],
    '2 d 1 h 01' => ['2027-01-12 11:01:00', 0, 8, 8, [], [['daily', 2, 12_000, 24_000], ['extra_hours', 2, 2_000, 4_000]]],
    '2 d 3 h' => ['2027-01-12 13:00:00', 0, 8, 8, [], [['daily', 2, 12_000, 24_000], ['extra_hours', 3, 2_000, 6_000]]],
    '2 d 5 h 01' => ['2027-01-12 15:01:00', 0, 8, 8, [], [['daily', 3, 12_000, 36_000]]],
    '7 d' => ['2027-01-17 10:00:00', 0, 8, 8, [], [['daily', 7, 10_000, 70_000]]],
    '2 d, 350 km' => ['2027-01-12 10:00:00', 350, 8, 8, [], [['daily', 2, 12_000, 24_000], ['extra_km', 150, 150, 22_500]]],
    '2 d, combustível 8 para 5' => ['2027-01-12 10:00:00', 0, 8, 5, [], [['daily', 2, 12_000, 24_000], ['fuel', 3, 4_000, 12_000]]],
    '2 d, combustível 5 para 8' => ['2027-01-12 10:00:00', 0, 5, 8, [], [['daily', 2, 12_000, 24_000]]],
    'tudo junto' => ['2027-01-12 13:00:00', 350, 8, 5, [['description' => 'Para-choque', 'cents' => 15_000]], [
        ['daily', 2, 12_000, 24_000],
        ['extra_hours', 3, 2_000, 6_000],
        ['extra_km', 150, 150, 22_500],
        ['fuel', 3, 4_000, 12_000],
        ['damage', 1, 15_000, 15_000],
    ]],
]);

test('diária que não divide por seis fecha em 18330 centavos', function (): void {
    $this->rental->update(['rate_snapshot' => ['tiers' => [1 => 10_000], 'km_per_day' => null, 'extra_km_cents' => 0, 'fuel_eighth_cents' => 0]]);
    $this->travelTo('2027-01-11 15:00:00');

    expect($this->service->close($this->rental, 10_000, 8)->total_cents)->toBe(18_330);
});

test('vale a tarifa copiada na reserva, não a de agora', function (): void {
    DB::table('rate_tiers')->update(['daily_cents' => 99_900]);
    $this->travelTo('2027-01-12 10:00:00');

    expect($this->service->close($this->rental, 10_000, 8)->total_cents)->toBe(24_000);
});

test('devolver antes do previsto cobra o uso, atualiza o km e libera o carro naquele minuto', function (): void {
    $this->travelTo('2027-01-11 09:30:00');
    $rest = new Period(now(), new DateTimeImmutable('2027-01-12 10:00:00'));

    $closed = $this->service->close($this->rental, 10_080, 8);

    expect($closed->ends_at->format('d/m H:i'))->toBe('11/01 09:30')
        ->and($closed->contracted_ends_at?->format('d/m H:i'))->toBe('12/01 10:00')
        ->and($closed->starts_at->format('d/m H:i'))->toBe('10/01 10:00')
        ->and($closed->total_cents)->toBe(12_000)
        ->and($this->vehicle->refresh()->odometer_km)->toBe(10_080)
        ->and(resolve(VehicleSchedule::class)->available($rest)->pluck('id')->all())->toBe([$this->vehicle->id])
        ->and($this->service->reserve(Customer::factory()->create(), $this->vehicle, $rest, User::factory()->create())->exists)->toBeTrue();
});

test('fechar de novo não duplica lançamento', function (): void {
    $this->travelTo('2027-01-12 10:00:00');
    $this->service->close($this->rental, 10_000, 8);

    expect(fn (): Rental => $this->service->close($this->rental, 10_500, 0))->toThrow(OperationRefusedException::class, 'locação já encerrada')
        ->and(RentalCharge::query()->count())->toBe(1)
        ->and($this->vehicle->refresh()->odometer_km)->toBe(10_000);
});

test('devolução com menos de um minuto é recusada com mensagem', function (string $now): void {
    $this->travelTo($now);

    expect(fn (): Rental => $this->service->close($this->rental, 10_000, 8))
        ->toThrow(OperationRefusedException::class, 'exige ao menos um minuto depois da retirada')
        ->and($this->rental->refresh()->status)->toBe(RentalStatus::Open);
})->with(['no mesmo segundo' => '2027-01-10 10:00:00', 'no mesmo minuto' => '2027-01-10 10:00:59']);

test('com um minuto completo a devolução fecha', function (): void {
    $this->travelTo('2027-01-10 10:01:00');

    expect($this->service->close($this->rental, 10_000, 8)->total_cents)->toBe(12_000);
});

test('só fecha locação que está na rua, com km que não anda para trás', function (): void {
    $this->travelTo('2027-01-12 10:00:00');
    $reserved = Rental::factory()->create();
    $cancelled = Rental::factory()->create(['status' => RentalStatus::Cancelled]);

    expect(fn (): Rental => $this->service->close($reserved, 10_000, 8))->toThrow(OperationRefusedException::class, 'ainda não retirada')
        ->and(fn (): Rental => $this->service->close($cancelled, 10_000, 8))->toThrow(OperationRefusedException::class, 'já cancelada')
        ->and(fn (): Rental => $this->service->close($this->rental, 9_999, 8))->toThrow(OperationRefusedException::class, 'menor que 10000 km')
        ->and($this->rental->refresh()->status)->toBe(RentalStatus::Open)
        ->and(RentalCharge::query()->count())->toBe(0);
});

test('a auditoria guarda a transição com o fim de antes e de depois', function (): void {
    config(['audit.console' => true]);
    $this->travelTo('2027-01-12 13:00:00');

    $this->service->close($this->rental, 10_000, 8);

    $audit = DB::table('audits')->where('auditable_type', Rental::class)->where('auditable_id', $this->rental->id)->sole();

    expect(json_decode((string) $audit->old_values, true, 512, JSON_THROW_ON_ERROR))->toMatchArray(['status' => 'open', 'ends_at' => '2027-01-12 10:00:00', 'total_cents' => null])
        ->and(json_decode((string) $audit->new_values, true, 512, JSON_THROW_ON_ERROR))->toMatchArray(['status' => 'closed', 'ends_at' => '2027-01-12 13:00:00', 'total_cents' => 30_000])
        ->and((string) $audit->new_values)->not->toContain('contracted_ends_at');
});

test('o contrato reaberto mostra o período impresso e a ficha mostra os dois fins', function (): void {
    $this->actingAs(User::factory()->create());
    $contract = fn (): string => (string) preg_replace('~\s+~', ' ', (string) $this->get(route('rentals.contract', $this->rental->id))->assertOk()->getContent());
    $before = $contract();
    $this->travelTo('2027-01-14 18:00:00');

    $this->service->close($this->rental, 10_000, 8);

    expect($contract())->toBe($before)->toContain('12/01/2027 10:00');

    $this->get(route('rentals.show', $this->rental->id))
        ->assertSee(['Fim combinado', '12/01/2027 10:00', 'Devolvido em', '14/01/2027 18:00']);
});
