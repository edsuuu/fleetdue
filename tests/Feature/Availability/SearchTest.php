<?php

declare(strict_types=1);

use App\Domain\Period;
use App\Exceptions\VehicleUnavailableException;
use App\Livewire\Availability\Search;
use App\Livewire\Rentals\Create;
use App\Models\Category;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\VehicleSchedule;
use Illuminate\Database\QueryException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo('2027-01-10 08:00:00');
    $this->category = Category::factory()->create(['name' => 'Econômico']);
    $this->car = fn (array $attributes = []): Vehicle => Vehicle::factory()->for($this->category)->create($attributes);
});

/**
 * @return list<int>
 */
function freeIds(string $start, string $end, string $category = ''): array
{
    $results = Livewire::actingAs(User::factory()->create())->test(Search::class)
        ->set(['starts_at' => $start, 'ends_at' => $end, 'category_id' => $category])
        ->call('search')
        ->assertHasNoErrors()
        ->viewData('results');

    return collect($results)->pluck('id')->sort()->values()->all();
}

test('visitante vai para o login', function (): void {
    $this->get('/disponibilidade')->assertRedirect(route('login'));
});

test('lista exatamente os veículos ativos livres no período inteiro', function (): void {
    $free = ($this->car)();
    $adjacent = ($this->car)();
    Rental::factory()->for($adjacent)->create(['starts_at' => '2027-01-12 10:00:00', 'ends_at' => '2027-01-15 10:00:00']);
    Rental::factory()->for($adjacent)->create(['starts_at' => '2027-01-18 10:00:00', 'ends_at' => '2027-01-19 10:00:00']);
    $cancelled = ($this->car)();
    Rental::factory()->for($cancelled)->create(['status' => 'cancelled', 'starts_at' => '2027-01-16 10:00:00', 'ends_at' => '2027-01-17 10:00:00']);

    Rental::factory()->for(($this->car)())->create(['starts_at' => '2027-01-17 09:00:00', 'ends_at' => '2027-01-20 10:00:00']);
    Maintenance::factory()->for(($this->car)())->create(['starts_at' => '2027-01-16 09:00:00', 'ends_at' => '2027-01-16 12:00:00']);
    ($this->car)(['active' => false]);
    $otherCategory = Vehicle::factory()->create();

    expect(freeIds('2027-01-15T10:00', '2027-01-18T10:00', (string) $this->category->id))->toBe([$free->id, $adjacent->id, $cancelled->id])
        ->and(freeIds('2027-01-15T10:00', '2027-01-18T10:00'))->toBe([$free->id, $adjacent->id, $cancelled->id, $otherCategory->id]);
});

test('carro que não voltou ou preso na oficina some, por mais distante que seja o período', function (): void {
    $out = ($this->car)();
    Rental::factory()->for($out)->open()->create(['starts_at' => '2027-01-08 10:00:00', 'ends_at' => '2027-01-10 10:00:00']);
    $shop = ($this->car)();
    Maintenance::factory()->for($shop)->create(['starts_at' => '2027-01-08 10:00:00', 'ends_at' => '2027-01-10 10:00:00']);

    expect(freeIds('2027-03-15T10:00', '2027-03-17T10:00'))->toBe([$out->id, $shop->id]);

    $this->travelTo('2027-01-10 10:00:00');

    expect(freeIds('2027-03-15T10:00', '2027-03-17T10:00'))->toBe([]);
});

test('a busca concorda com a conferência que a reserva faz', function (): void {
    mt_srand(5);
    $vehicles = collect(range(1, 8))->map(fn (): Vehicle => ($this->car)());

    foreach (range(1, 60) as $ignored) {
        $start = now()->addHours(mt_rand(-96, 240))->startOfHour();
        $factory = mt_rand(0, 3) === 0 ? Maintenance::factory() : Rental::factory()->state(['status' => ['reserved', 'open', 'closed', 'cancelled'][mt_rand(0, 3)]]);

        try {
            $factory->for($vehicles[mt_rand(0, 7)])->create(['starts_at' => $start, 'ends_at' => $start->addHours(mt_rand(1, 72))]);
        } catch (QueryException) {
            // Sobreposição recusada pelo gatilho ou segunda locação aberta: não entra.
        }
    }

    $schedule = resolve(VehicleSchedule::class);

    foreach (range(0, 20) as $step) {
        $start = new DateTimeImmutable(sprintf('2027-01-10 %02d:00', $step));
        $period = new Period($start->modify(sprintf('+%d days', $step % 7)), $start->modify(sprintf('+%d days', $step % 7 + 2)));
        $expected = $vehicles->filter(fn (Vehicle $vehicle): bool => $schedule->conflicts($vehicle->id, $period)->isEmpty())->pluck('id')->values()->all();

        expect($schedule->available($period)->orderBy('id')->pluck('id')->all())->toBe($expected);
    }
});

test('mostra o valor estimado e o atalho para reservar o carro', function (): void {
    $vehicle = ($this->car)(['plate' => 'ABC1234']);

    Livewire::actingAs(User::factory()->create())->test(Search::class)
        ->set(['starts_at' => '2027-01-15T10:00', 'ends_at' => '2027-01-17T13:00'])
        ->call('search')
        ->assertSee('ABC-1234')
        ->assertSee('R$ 300,00')
        ->assertSee(route('rentals.create', ['veiculo' => $vehicle->id, 'inicio' => '2027-01-15T10:00', 'fim' => '2027-01-17T13:00']));
});

test('categoria sem tarifa aparece sem valor e sem atalho', function (): void {
    $vehicle = Vehicle::factory()->create();
    $vehicle->category->rateTiers()->delete();

    Livewire::actingAs(User::factory()->create())->test(Search::class)
        ->set(['starts_at' => '2027-01-15T10:00', 'ends_at' => '2027-01-17T10:00'])
        ->call('search')
        ->assertSee('Sem tarifa')
        ->assertDontSee('veiculo='.$vehicle->id);
});

test('antes de buscar não há resultado; sem carro livre, a tela diz', function (): void {
    $screen = Livewire::actingAs(User::factory()->create())->test(Search::class);

    expect($screen->viewData('results'))->toBeNull();

    $screen->set(['starts_at' => '2027-01-15T10:00', 'ends_at' => '2027-01-17T10:00'])
        ->call('search')
        ->assertSee('Nenhum carro livre no período');
});

test('entrada inválida para na tela e apaga o resultado anterior', function (array $input, string $field): void {
    ($this->car)();

    $screen = Livewire::actingAs(User::factory()->create())->test(Search::class)
        ->set(['starts_at' => '2027-01-15T10:00', 'ends_at' => '2027-01-17T10:00'])
        ->call('search')
        ->set($input)
        ->call('search')
        ->assertHasErrors($field);

    expect($screen->viewData('results'))->toBeNull();
})->with([
    'data torta' => [['starts_at' => '15/01/2027'], 'starts_at'],
    'fim antes do início' => [['ends_at' => '2027-01-14T10:00'], 'ends_at'],
    'início antes de hoje' => [['starts_at' => '2027-01-09T10:00'], 'starts_at'],
    'categoria inventada' => [['category_id' => '999'], 'category_id'],
]);

test('a nova reserva abre preenchida pelo atalho e ignora parâmetro torto', function (): void {
    $user = User::factory()->create();

    Livewire::actingAs($user)->withQueryParams(['veiculo' => '7', 'inicio' => '2027-01-15T10:00', 'fim' => '2027-01-17T10:00'])
        ->test(Create::class)
        ->assertSet('vehicle_id', '7')
        ->assertSet('starts_at', '2027-01-15T10:00')
        ->assertSet('ends_at', '2027-01-17T10:00');

    $this->actingAs($user)->get('/locacoes/nova?veiculo[]=1&inicio[a]=2')->assertOk();
});

test('carro vencido escolhido à mão continua recusado na reserva', function (): void {
    $vehicle = ($this->car)();
    Rental::factory()->for($vehicle)->open()->create(['starts_at' => '2027-01-08 10:00:00', 'ends_at' => '2027-01-09 10:00:00']);

    expect(fn () => resolve(VehicleSchedule::class)->ensureFree($vehicle->id, new Period(new DateTimeImmutable('2027-02-01'), new DateTimeImmutable('2027-02-02'))))
        ->toThrow(VehicleUnavailableException::class, 'carro ainda não voltou');
});
