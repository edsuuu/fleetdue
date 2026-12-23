<?php

declare(strict_types=1);

use App\Livewire\Rentals\Create;
use App\Livewire\Rentals\Index;
use App\Models\Customer;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo('2027-01-05 08:00:00');
});

test('visitante vai para o login', function (string $path): void {
    $this->get($path)->assertRedirect(route('login'));
})->with(['/locacoes', '/locacoes/nova']);

test('reserva pela tela aparece na lista com o valor estimado', function (): void {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['name' => 'Cliente Inventado', 'cpf' => '12345678909']);
    $vehicle = Vehicle::factory()->create(['plate' => 'ABC1234']);

    $this->actingAs($user)->get(route('rentals.create'))
        ->assertOk()
        ->assertSee('***.456.789-**')
        ->assertDontSee('12345678909')
        ->assertDontSee('123.456.789-09');

    Livewire::actingAs($user)->test(Create::class)
        ->set('customer_id', (string) $customer->id)
        ->set('vehicle_id', (string) $vehicle->id)
        ->set('starts_at', '2027-01-10T10:00')
        ->set('ends_at', '2027-01-12T13:00')
        ->call('reserve')
        ->assertHasNoErrors()
        ->assertRedirect(route('rentals.index'));

    $this->get(route('rentals.index'))
        ->assertOk()
        ->assertSeeInOrder(['Cliente Inventado', 'ABC-1234', '10/01/2027 10:00', '12/01/2027 13:00', 'Reservada', 'R$ 300,00']);
});

test('segunda reserva no mesmo período mostra o conflito e não grava', function (): void {
    $vehicle = Vehicle::factory()->create();
    $rental = Rental::factory()->for($vehicle)->create(['starts_at' => '2027-01-10 10:00:00', 'ends_at' => '2027-01-12 10:00:00']);

    Livewire::actingAs(User::factory()->create())->test(Create::class)
        ->set('customer_id', (string) Customer::factory()->create()->id)
        ->set('vehicle_id', (string) $vehicle->id)
        ->set('starts_at', '2027-01-11T10:00')
        ->set('ends_at', '2027-01-13T10:00')
        ->call('reserve')
        ->assertNoRedirect()
        ->assertSee(sprintf('ocupado por locação nº %d de 10/01/2027 10:00 a 12/01/2027 10:00', $rental->id));

    expect(Rental::query()->count())->toBe(1);
});

test('entrada inválida para na tela', function (array $input, string $field): void {
    $valid = [
        'customer_id' => (string) Customer::factory()->create()->id,
        'vehicle_id' => (string) Vehicle::factory()->create()->id,
        'starts_at' => '2027-01-10T10:00',
        'ends_at' => '2027-01-12T10:00',
    ];

    Livewire::actingAs(User::factory()->create())->test(Create::class)
        ->set([...$valid, ...$input])
        ->call('reserve')
        ->assertHasErrors($field);

    expect(Rental::query()->count())->toBe(0);
})->with([
    'sem cliente' => [['customer_id' => ''], 'customer_id'],
    'cliente que não existe' => [['customer_id' => '999'], 'customer_id'],
    'veículo que não existe' => [['vehicle_id' => '1 OR 1=1'], 'vehicle_id'],
    'data torta' => [['starts_at' => '10/01/2027'], 'starts_at'],
    'dia que não existe' => [['starts_at' => '2027-02-30T10:00', 'ends_at' => '2027-03-05T10:00'], 'starts_at'],
    'fim antes do início' => [['ends_at' => '2027-01-09T10:00'], 'ends_at'],
    'fim igual ao início' => [['ends_at' => '2027-01-10T10:00'], 'ends_at'],
    'período que já passou' => [['starts_at' => '2027-01-05T00:00', 'ends_at' => '2027-01-05T07:00'], 'ends_at'],
]);

test('locação em aberto vencida aparece como atrasada', function (): void {
    Rental::factory()->open()->create(['starts_at' => '2027-01-02 10:00:00', 'ends_at' => '2027-01-04 10:00:00']);

    Livewire::actingAs(User::factory()->create())->test(Index::class)->assertSee('Atrasada');
});
