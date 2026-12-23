<?php

declare(strict_types=1);

use App\Domain\Plate;
use App\Domain\RentalStatus;
use App\Livewire\Fleet\Index;
use App\Models\Category;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\MaintenanceService;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo('2027-01-05 08:00:00');
    $this->actingAs(User::factory()->create());
    $this->category = Category::factory()->create();
    $this->filled = fn (array $values = []) => Livewire::test(Index::class)->call('create')->set([
        'category_id' => (string) $this->category->id,
        'plate' => 'abc-1234',
        'brand' => 'Fiat',
        'model' => 'Mobi',
        'year' => '2026',
        'color' => 'Branco',
        'odometer_km' => '1500',
        'next_service_km' => '',
        ...$values,
    ]);
});

test('cadastra placa antiga e placa Mercosul, normalizadas', function (string $typed, string $stored): void {
    ($this->filled)(['plate' => $typed])->call('save')->assertHasNoErrors()->assertSet('showForm', false);

    expect(Vehicle::query()->sole()->only(['plate', 'odometer_km', 'next_service_km', 'active']))
        ->toBe(['plate' => $stored, 'odometer_km' => 1500, 'next_service_km' => null, 'active' => true]);
})->with([
    'antiga com hífen' => ['abc-1234', 'ABC1234'],
    'Mercosul com espaço' => ['abc 1d23', 'ABC1D23'],
]);

test('placa repetida é recusada mesmo digitada de outro jeito', function (): void {
    Vehicle::factory()->create(['plate' => 'ABC1234']);

    ($this->filled)()->call('save')->assertHasErrors('plate');

    expect(Vehicle::query()->count())->toBe(1);
});

test('entrada inválida não grava', function (array $input, string $field): void {
    ($this->filled)($input)->call('save')->assertHasErrors($field);

    expect(Vehicle::query()->count())->toBe(0);
})->with([
    'placa torta' => [['plate' => 'AB-12'], 'plate'],
    'categoria que não existe' => [['category_id' => '999'], 'category_id'],
    'ano antigo demais' => [['year' => '1900'], 'year'],
    'km negativo' => [['odometer_km' => '-1'], 'odometer_km'],
    'revisão que não é número' => [['next_service_km' => 'dez mil'], 'next_service_km'],
    'sem modelo' => [['model' => '  '], 'model'],
]);

test('edita e desativa um veículo sem reserva', function (): void {
    $vehicle = Vehicle::factory()->create();

    Livewire::test(Index::class)->call('edit', $vehicle->id)
        ->assertSet('plate', Plate::format($vehicle->plate))
        ->set('color', 'Azul')
        ->set('active', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($vehicle->refresh()->only(['color', 'active']))->toBe(['color' => 'Azul', 'active' => false]);
});

test('carro com reserva ou na rua não é desativado', function (RentalStatus $status): void {
    $vehicle = Vehicle::factory()->create();
    $rental = Rental::factory()->for($vehicle)->create(['status' => $status]);

    Livewire::test(Index::class)->call('edit', $vehicle->id)
        ->set('active', false)
        ->call('save')
        ->assertHasErrors('active')
        ->assertSee('locação nº '.$rental->id);

    expect($vehicle->refresh()->active)->toBeTrue();
})->with([RentalStatus::Reserved, RentalStatus::Open]);

test('a lista busca por placa ou modelo e marca a revisão vencida', function (): void {
    Vehicle::factory()->create(['plate' => 'ABC1234', 'model' => 'Mobi', 'odometer_km' => 10_000, 'next_service_km' => 10_000]);
    Vehicle::factory()->create(['plate' => 'XYZ9K88', 'model' => 'Onix']);

    Livewire::test(Index::class)
        ->assertSee('Revisão vencida')
        ->set('search', 'abc-12')->assertSee('Mobi')->assertDontSee('Onix')
        ->set('search', 'oni')->assertSee('Onix')->assertDontSee('Mobi')
        ->set('search', 'nada disso')->assertSee('Nenhum veículo encontrado');
});

test('o quadro aberto antes não desfaz o que outra pessoa gravou no veículo', function (Closure $otherDesk, string $column, int|bool $kept): void {
    $vehicle = Vehicle::factory()->create(['color' => 'Prata', 'odometer_km' => 50_000, 'next_service_km' => 51_000]);
    $component = Livewire::test(Index::class)->call('edit', $vehicle->id);

    $otherDesk($vehicle->fresh());

    $component->set('color', 'Azul')->call('save')
        ->assertHasErrors('active')
        ->assertSet('showForm', true)
        ->assertSee('mudou enquanto o quadro estava aberto');

    expect($vehicle->refresh()->{$column})->toBe($kept)
        ->and($vehicle->color)->toBe('Prata');

    $component->call('edit', $vehicle->id)->set('color', 'Azul')->call('save')->assertHasNoErrors();

    expect($vehicle->refresh()->{$column})->toBe($kept)
        ->and($vehicle->color)->toBe('Azul');
})->with([
    'manutenção concluída com mais quilômetros' => [function (Vehicle $vehicle): void {
        $maintenance = Maintenance::factory()->for($vehicle)->create(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);

        resolve(MaintenanceService::class)->complete($maintenance, 30_000, 52_000);
    }, 'odometer_km', 52_000],
    'veículo desativado' => [fn (Vehicle $vehicle) => $vehicle->update(['active' => false]), 'active', false],
]);

test('o carro editado sai da busca na página 2 e a tela volta para a anterior', function (): void {
    $vehicles = Vehicle::factory()->count(21)->create(['brand' => 'Fiat', 'model' => 'Mobi']);

    Livewire::test(Index::class)->set('search', 'mobi')->call('setPage', 2)
        ->call('edit', $vehicles->sortBy('plate')->last()->id)
        ->set('model', 'Argo')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDontSee('Nenhum veículo encontrado')
        ->assertSet('paginators.page', 1);
});
