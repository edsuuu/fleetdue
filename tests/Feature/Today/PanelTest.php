<?php

declare(strict_types=1);

use App\Domain\FineStatus;
use App\Domain\Plate;
use App\Livewire\Today\Index;
use App\Models\Customer;
use App\Models\Fine;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CounterBoard;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo('2027-01-10 12:00:00');
});

/**
 * @return array<string, list<int>> lista => ids mostrados
 */
function panelIds(): array
{
    return array_map(fn (array $list): array => collect($list['rows'])->pluck('id')->sort()->values()->all(), resolve(CounterBoard::class)->lists());
}

test('visitante vai para o login e a entrada do sistema é o painel', function (): void {
    $this->get('/hoje')->assertRedirect(route('login'));
    $this->get('/')->assertRedirect('/hoje');
});

test('cada lista traz exatamente o que está no banco', function (): void {
    $rental = fn (string $status, string $start, string $end): Rental => Rental::factory()->create(['status' => $status, 'starts_at' => $start, 'ends_at' => $end]);

    $pickupLater = $rental('reserved', '2027-01-10 18:00:00', '2027-01-12 18:00:00');
    $pickupPast = $rental('reserved', '2027-01-10 09:00:00', '2027-01-11 09:00:00');
    $missed = $rental('reserved', '2027-01-09 09:00:00', '2027-01-13 09:00:00');
    $returnToday = $rental('open', '2027-01-08 10:00:00', '2027-01-10 23:59:00');
    $overdueToday = $rental('open', '2027-01-07 10:00:00', '2027-01-10 12:00:00');
    $overdueOld = $rental('open', '2027-01-01 10:00:00', '2027-01-03 10:00:00');

    // Nenhuma destas entra em lista alguma.
    $rental('reserved', '2027-01-11 00:00:00', '2027-01-12 00:00:00');
    $rental('cancelled', '2027-01-10 09:00:00', '2027-01-11 09:00:00');
    $rental('cancelled', '2027-01-08 09:00:00', '2027-01-11 09:00:00');
    $rental('closed', '2027-01-08 09:00:00', '2027-01-10 10:00:00');
    $rental('open', '2027-01-09 10:00:00', '2027-01-11 00:00:00');

    $maintenance = fn (string $start, string $end, ?string $done = null): Maintenance => Maintenance::factory()->create(['starts_at' => $start, 'ends_at' => $end, 'completed_at' => $done]);

    $inShop = $maintenance('2027-01-10 12:00:00', '2027-01-11 12:00:00');
    $stuck = $maintenance('2027-01-02 08:00:00', '2027-01-03 08:00:00');
    $maintenance('2027-01-10 13:00:00', '2027-01-11 12:00:00');
    $maintenance('2027-01-05 08:00:00', '2027-01-06 08:00:00', '2027-01-06 07:00:00');

    $due = Vehicle::factory()->create(['odometer_km' => 20_000, 'next_service_km' => 20_000]);
    Vehicle::factory()->create(['odometer_km' => 30_000, 'next_service_km' => 20_000, 'active' => false]);

    $pending = Fine::factory()->create();
    Fine::factory()->create(['status' => FineStatus::Charged]);
    Fine::factory()->create(['status' => FineStatus::Paid]);

    expect(panelIds())->toBe([
        'pickups' => [$pickupLater->id, $pickupPast->id],
        'returns' => [$returnToday->id],
        'overdue' => [$overdueToday->id, $overdueOld->id],
        'missed' => [$missed->id],
        'maintenance' => [$inShop->id, $stuck->id],
        'service' => [$due->id],
        'fines' => [$pending->id],
    ]);
});

test('cada contador repete a contagem da lista e leva a ela', function (): void {
    Rental::factory()->count(3)->sequence(
        ['starts_at' => '2027-01-10 14:00:00', 'ends_at' => '2027-01-11 14:00:00'],
        ['starts_at' => '2027-01-10 15:00:00', 'ends_at' => '2027-01-11 15:00:00'],
        ['starts_at' => '2027-01-10 16:00:00', 'ends_at' => '2027-01-11 16:00:00'],
    )->create();

    $html = (string) $this->actingAs(User::factory()->create())->get('/hoje')->getContent();

    expect($html)->toMatch('~href="[^"]*/hoje\?lista=pickups"[^>]*>\s*<strong[^>]*>3</strong>\s*<span>Retiradas</span>~')
        ->toMatch('~href="[^"]*/hoje\?lista=overdue"[^>]*>\s*<strong[^>]*>0</strong>\s*<span>Atrasadas</span>~');
});

test('a linha da retirada leva à ficha, com cliente e placa, sem CPF', function (): void {
    $customer = Customer::factory()->create(['name' => 'Cliente Inventado', 'cpf' => '12345678909']);
    $rental = Rental::factory()->for($customer)->for(Vehicle::factory()->create(['plate' => 'ABC1234']))
        ->create(['starts_at' => '2027-01-10 09:00:00', 'ends_at' => '2027-01-12 09:00:00']);

    $this->actingAs(User::factory()->create())->get('/hoje')
        ->assertOk()
        ->assertSee(route('rentals.show', $rental->id))
        ->assertSeeInOrder(['Cliente Inventado', 'ABC-1234'])
        ->assertSee('horário já passou')
        ->assertDontSee('123.456.789-09')
        ->assertDontSee('456.789');
});

test('sem nada na lista, ela diz que está vazia', function (string $list, string $empty): void {
    Vehicle::factory()->create();

    Livewire::withQueryParams(['lista' => $list])->actingAs(User::factory()->create())->test(Index::class)
        ->assertSee($empty)
        ->assertSee('Nenhum carro para mostrar na linha do tempo.')
        ->assertDontSee('Nenhum veículo na frota');
})->with([
    ['pickups', 'Nenhuma retirada marcada para hoje.'],
    ['returns', 'Nenhuma devolução prevista para o resto do dia.'],
    ['overdue', 'Nenhum carro atrasado.'],
    ['missed', 'Nenhuma reserva ficou para trás.'],
    ['maintenance', 'Nenhum carro na oficina.'],
    ['service', 'Nenhuma revisão vencida.'],
    ['fines', 'Nenhuma multa pendente.'],
]);

test('o contador filtra a linha do tempo e mostra só a lista dele', function (): void {
    $late = Rental::factory()->open()->create(['starts_at' => '2027-01-07 10:00:00', 'ends_at' => '2027-01-09 10:00:00']);
    $today = Rental::factory()->create(['starts_at' => '2027-01-10 18:00:00', 'ends_at' => '2027-01-11 18:00:00']);
    $free = Vehicle::factory()->create();

    $panel = fn (array $query): Testable => Livewire::withQueryParams($query)->actingAs(User::factory()->create())->test(Index::class);

    $panel(['lista' => 'overdue'])
        ->assertViewHas('vehicleIds', [$late->vehicle_id])
        ->assertViewHas('lists', fn (array $lists): bool => array_keys($lists) === ['overdue'])
        ->assertSee(Plate::format($late->vehicle->plate))
        ->assertDontSee(Plate::format($today->vehicle->plate))
        ->assertDontSee(Plate::format($free->plate));

    // Sem contador, embaixo fica só o que pede atenção; em cima, a frota inteira.
    foreach ([[], ['lista' => 'xyz'], ['lista' => ['overdue']], ['carro' => 'xyz'], ['carro' => '999999']] as $query) {
        $panel($query)
            ->assertViewHas('vehicleIds', is_null(...))
            ->assertViewHas('lists', fn (array $lists): bool => array_keys($lists) === ['overdue'])
            ->assertSee(Plate::format($free->plate));
    }

    $late->update(['status' => 'closed', 'ends_at' => '2027-01-09 10:00:00']);
    $panel([])->assertViewHas('lists', fn (array $lists): bool => array_keys($lists) === ['pickups']);
});

test('o carro escolhido fica sozinho na linha e mostra as ocupações dele', function (): void {
    $rental = Rental::factory()->create(['starts_at' => '2027-01-12 10:00:00', 'ends_at' => '2027-01-14 10:00:00']);
    $other = Vehicle::factory()->create();

    $this->actingAs(User::factory()->create())->get('/hoje?carro='.$rental->vehicle_id)
        ->assertOk()
        ->assertSee(sprintf('Locação nº %d', $rental->id))
        ->assertSee(route('fleet.index'))
        ->assertSee('Ver a frota inteira')
        ->assertDontSee('Ver em tabela')
        ->assertDontSee(Plate::format($other->plate));

    $this->get('/hoje')->assertSee('/hoje?carro='.$rental->vehicle_id);
});

test('o painel mostra a data por extenso e a linha do tempo da frota', function (): void {
    Vehicle::factory()->create(['plate' => 'ABC1234']);

    $this->actingAs(User::factory()->create())->get('/hoje')
        ->assertSee('Domingo, 10 de janeiro')
        ->assertSee('Linha do tempo, próximos 14 dias')
        ->assertSee('ABC-1234');
});
