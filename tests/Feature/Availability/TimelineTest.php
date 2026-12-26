<?php

declare(strict_types=1);

use App\Livewire\Availability\Timeline;
use App\Models\Customer;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo('2027-01-10 08:30:00');
});

/**
 * @return array<int, list<array{string, string, int, int}>> veículo => [ocupação, estado, hora inicial, hora final]
 */
function timelineBars(int $page = 1): array
{
    $rows = Livewire::actingAs(User::factory()->create())->test(Timeline::class)->call('setPage', $page)->viewData('rows');
    $bars = [];

    foreach ($rows as $row) {
        $bars[$row['vehicle_id']] = array_map(fn (array $bar): array => [$bar['key'], $bar['state'], $bar['from'], $bar['to']], $row['bars']);
    }

    return $bars;
}

test('cada ocupação dos próximos 14 dias ocupa as horas certas', function (): void {
    [$reserved, $out, $late, $shop, $stuck, $idle] = Vehicle::factory()->count(6)->sequence(
        ['model' => 'A'], ['model' => 'B'], ['model' => 'C'], ['model' => 'D'], ['model' => 'E'], ['model' => 'F'],
    )->create()->all();

    $next = Rental::factory()->for($reserved)->create(['starts_at' => '2027-01-12 10:00:00', 'ends_at' => '2027-01-14 12:30:00']);
    $open = Rental::factory()->for($out)->open()->create(['starts_at' => '2027-01-08 10:00:00', 'ends_at' => '2027-01-11 18:00:00']);
    $overdue = Rental::factory()->for($late)->open()->create(['starts_at' => '2027-01-02 10:00:00', 'ends_at' => '2027-01-09 10:00:00']);
    $workshop = Maintenance::factory()->for($shop)->create(['starts_at' => '2027-01-23 00:00:00', 'ends_at' => '2027-01-30 00:00:00']);
    $forgotten = Maintenance::factory()->for($stuck)->create(['starts_at' => '2027-01-04 08:00:00', 'ends_at' => '2027-01-05 08:00:00']);

    // Fora da janela ou sem ocupar: não aparecem.
    Rental::factory()->for($idle)->create(['status' => 'cancelled', 'starts_at' => '2027-01-12 10:00:00', 'ends_at' => '2027-01-13 10:00:00']);
    Rental::factory()->for($idle)->create(['status' => 'closed', 'starts_at' => '2027-01-08 10:00:00', 'ends_at' => '2027-01-10 00:00:00']);
    Rental::factory()->for($idle)->create(['starts_at' => '2027-01-24 00:00:00', 'ends_at' => '2027-01-25 00:00:00']);
    Maintenance::factory()->for($idle)->create(['starts_at' => '2027-01-06 08:00:00', 'ends_at' => '2027-01-07 08:00:00', 'completed_at' => '2027-01-07 08:00:00']);

    expect(timelineBars())->toBe([
        $reserved->id => [['rental-'.$next->id, 'reserved', 58, 108]],
        $out->id => [['rental-'.$open->id, 'open', 0, 42]],
        $late->id => [['rental-'.$overdue->id, 'late', 0, 336]],
        $shop->id => [['maintenance-'.$workshop->id, 'maintenance', 312, 336]],
        $stuck->id => [['maintenance-'.$forgotten->id, 'late', 0, 336]],
        $idle->id => [],
    ]);
});

test('bate com o banco numa carga variada', function (): void {
    mt_srand(11);
    $vehicles = Vehicle::factory()->count(10)->create();

    foreach (range(1, 120) as $ignored) {
        $start = now()->addHours(mt_rand(-240, 480))->startOfHour();
        $factory = mt_rand(0, 3) === 0 ? Maintenance::factory() : Rental::factory()->state(['status' => ['reserved', 'open', 'closed', 'cancelled'][mt_rand(0, 3)]]);

        try {
            $factory->for($vehicles[mt_rand(0, 9)])->create(['starts_at' => $start, 'ends_at' => $start->addHours(mt_rand(1, 96))]);
        } catch (QueryException) {
            // Sobreposição recusada pelo gatilho ou segunda locação aberta: não entra.
        }
    }

    [$from, $to, $now] = ['2027-01-10 00:00:00', '2027-01-24 00:00:00', '2027-01-10 08:30:00'];

    foreach (timelineBars() as $vehicleId => $bars) {
        $rentals = DB::table('rentals')->where('vehicle_id', $vehicleId)->where('status', '<>', 'cancelled')
            ->whereRaw("starts_at < ? and (ends_at > ? or (status = 'open' and ends_at <= ?))", [$to, $from, $now])->pluck('id');
        $maintenances = DB::table('maintenances')->where('vehicle_id', $vehicleId)
            ->whereRaw('starts_at < ? and (ends_at > ? or (completed_at is null and ends_at <= ?))', [$to, $from, $now])->pluck('id');
        $expected = [...$rentals->map(fn (int $id): string => 'rental-'.$id), ...$maintenances->map(fn (int $id): string => 'maintenance-'.$id)];

        expect(collect($bars)->pluck(0)->sort()->values()->all())->toBe(collect($expected)->sort()->values()->all());
    }
});

test('cada barra é um link com o texto completo, e há a mesma informação em tabela', function (): void {
    $vehicle = Vehicle::factory()->create(['plate' => 'ABC1234']);
    $customer = Customer::factory()->create(['name' => 'Cliente Inventado']);
    $rental = Rental::factory()->for($vehicle)->for($customer)->create(['starts_at' => '2027-01-12 10:00:00', 'ends_at' => '2027-01-14 10:00:00']);
    Maintenance::factory()->for($vehicle)->create(['starts_at' => '2027-01-16 08:00:00', 'ends_at' => '2027-01-17 08:00:00']);

    Livewire::actingAs(User::factory()->create())->test(Timeline::class)
        ->assertSee(route('rentals.show', $rental->id))
        ->assertSee(route('maintenances.index'))
        ->assertSee(sprintf('Reservada Cliente Inventado: locação nº %d, de 12/01 10:00 a 14/01 10:00, ABC-1234', $rental->id))
        ->assertSee('Ver em tabela')
        ->assertSeeInOrder(['<table', 'ABC-1234', 'Cliente Inventado', '12/01/2027 10:00', '14/01/2027 10:00', 'Reservada', 'Revisão', '16/01/2027 08:00', 'Manutenção'], false);
});

test('a barra curta leva a inicial do estado, para não depender só da cor', function (): void {
    Rental::factory()->create(['starts_at' => '2027-01-12 10:00:00', 'ends_at' => '2027-01-13 10:00:00']);

    Livewire::actingAs(User::factory()->create())->test(Timeline::class)
        ->assertSeeHtml('<span class="timeline-code" aria-hidden="true">R</span>');
});

test('mostra 14 dias a partir de hoje', function (): void {
    Vehicle::factory()->create();

    $days = Livewire::actingAs(User::factory()->create())->test(Timeline::class)->viewData('days');

    expect($days)->toHaveCount(14)
        ->and($days[0]['date'])->toBe('2027-01-10')
        ->and($days[0]['today'])->toBeTrue()
        ->and($days[13]['date'])->toBe('2027-01-23');
});

test('carro inativo só entra se ainda tiver ocupação na janela', function (): void {
    $sold = Vehicle::factory()->create(['active' => false]);
    $preparing = Vehicle::factory()->create(['active' => false]);
    Maintenance::factory()->for($preparing)->create();

    expect(array_keys(timelineBars()))->toBe([$preparing->id]);
});

test('frota grande é paginada e sem frota a tela diz o que fazer', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Timeline::class)->assertSee('Nenhum veículo na frota');

    Vehicle::factory()->count(23)->create();

    expect(timelineBars())->toHaveCount(20)
        ->and(timelineBars(2))->toHaveCount(3)
        ->and(timelineBars(9))->toHaveCount(3);
});

test('o filtro de carros vale para a frota inteira e volta para a primeira página', function (): void {
    $fleet = Vehicle::factory()->count(5)->create();
    $busy = Vehicle::factory()->create(['active' => false]);
    Maintenance::factory()->for($busy)->create();

    $shown = fn (?array $ids): array => Livewire::actingAs(User::factory()->create())->test(Timeline::class, ['vehicleIds' => $ids])
        ->viewData('rows')->pluck('vehicle_id')->sort()->values()->all();

    expect($shown(null))->toHaveCount(6)
        ->and($shown([$fleet[1]->id, $busy->id]))->toBe([$fleet[1]->id, $busy->id])
        ->and($shown([]))->toBe([]);

    $timeline = Livewire::withQueryParams(['page' => 2])->test(Timeline::class, ['perPage' => 2]);
    expect($timeline->viewData('rows')->currentPage())->toBe(2);

    $component = $timeline->instance();
    $component->updatedVehicleIds();

    expect($component->getPage())->toBe(1);
});

test('a régua recebe a hora em que cada carro tem de sair ou voltar', function (): void {
    $vehicle = Vehicle::factory()->create();
    // Agora são 08:30. O que vence às 10:45 só conta às 11:00.
    Rental::factory()->for($vehicle)->open()->create(['starts_at' => '2027-01-08 10:00:00', 'ends_at' => '2027-01-10 10:45:00']);
    Rental::factory()->for($vehicle)->create(['starts_at' => '2027-01-11 09:00:00', 'ends_at' => '2027-01-30 09:00:00']);
    Rental::factory()->for(Vehicle::factory())->open()->create(['starts_at' => '2027-01-02 10:00:00', 'ends_at' => '2027-01-09 10:00:00']);
    Maintenance::factory()->for(Vehicle::factory())->create(['starts_at' => '2027-01-12 08:00:00', 'ends_at' => '2027-01-13 08:00:00']);

    $timeline = Livewire::actingAs(User::factory()->create())->test(Timeline::class)->assertSeeHtml('id="regua"');

    preg_match_all('/data-due="(\d+)" data-state="(\w+)"/', $timeline->html(), $found, PREG_SET_ORDER);

    expect(array_map(fn (array $bar): array => [$bar[1], $bar[2]], $found))->toBe([['11', 'open'], ['33', 'reserved']]);
});
